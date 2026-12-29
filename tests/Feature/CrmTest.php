<?php
namespace Tests\Feature;

use App\Models\{AccessToken,AuditLog,FollowUp,Lead,User};
use App\Services\TokenService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,Storage};
use Tests\TestCase;

class CrmTest extends TestCase
{
    private function person(string $role='admin',string $status='active'): User { return User::factory()->create(['role'=>$role,'status'=>$status,'password'=>'TestPassword1234']); }
    private function lead(User $owner,array $extra=[]): Lead { return Lead::create(array_merge(['name'=>'Customer example','email'=>'lead@example.test','owner_id'=>$owner->id,'source'=>'website','stage'=>'qualified','priority'=>'high','value'=>399],$extra)); }

    public function test_public_registration_creates_pending_user_and_lead_without_role_escalation(): void
    {
        $this->post('/register',['name'=>'New customer','email'=>'new@example.test','phone'=>'0812345678','line_id'=>'example','company'=>'Example shop','interest'=>'Content','source'=>'facebook','password'=>'NewPassword1234','password_confirmation'=>'NewPassword1234','consent'=>'1','role'=>'admin','status'=>'active'])->assertRedirect(route('account'));
        $user=User::whereEmail('new@example.test')->firstOrFail();
        $this->assertSame('user',$user->role);$this->assertSame('pending',$user->status);
        $this->assertDatabaseHas('leads',['user_id'=>$user->id,'email'=>$user->email,'source'=>'facebook']);
        $this->assertDatabaseCount('access_tokens',0);
        $this->get('/account')->assertOk()->assertSee('รอผู้ดูแลตรวจสอบ');
        $this->get('/admin')->assertForbidden();
    }

    public function test_setup_is_local_only_and_closes_after_initial_admin(): void
    {
        $this->withServerVariables(['REMOTE_ADDR'=>'10.0.0.8'])->get('/admin/setup')->assertNotFound();
        $this->withServerVariables(['REMOTE_ADDR'=>'127.0.0.1'])->get('/admin/setup')->assertOk();
        $this->post('/admin/setup',['name'=>'Owner','email'=>'owner@example.test','password'=>'OwnerPassword1234','password_confirmation'=>'OwnerPassword1234'])->assertRedirect(route('admin.dashboard'));
        $this->assertDatabaseHas('users',['email'=>'owner@example.test','role'=>'admin','status'=>'active']);
        $this->get('/admin/setup')->assertNotFound();
    }

    public function test_authentication_denies_suspended_users_and_guest_admin_access(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));
        $user=$this->person('user','suspended');
        $this->post('/login',['email'=>$user->email,'password'=>'TestPassword1234'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_pages_render_with_real_models(): void
    {
        $admin=$this->person();$customer=$this->person('user');$lead=$this->lead($admin,['user_id'=>$customer->id]);
        FollowUp::create(['lead_id'=>$lead->id,'owner_id'=>$admin->id,'title'=>'Call customer','due_at'=>now()->subHour()]);
        $this->actingAs($admin);
        foreach(['/admin','/admin/leads','/admin/leads/create','/admin/leads/'.$lead->id,'/admin/leads/'.$lead->id.'/edit','/admin/leads/archived','/admin/pipeline','/admin/follow-ups','/admin/users','/admin/users/create','/admin/users/'.$customer->id,'/admin/tokens','/admin/audit','/account'] as $path) $this->get($path)->assertOk();
    }

    public function test_sales_can_only_access_assigned_leads_and_cannot_manage_users_or_tokens(): void
    {
        $sales=$this->person('sales');$other=$this->person('sales');
        $mine=$this->lead($sales,['name'=>'Visible customer']);$theirs=$this->lead($other,['name'=>'Hidden customer','email'=>'other@example.test']);
        $this->actingAs($sales)->get('/admin/leads')->assertOk()->assertSee('Visible customer')->assertDontSee('Hidden customer');
        $this->get('/admin/leads/'.$theirs->id)->assertForbidden();
        $this->patch('/admin/leads/'.$theirs->id.'/stage',['stage'=>'won'])->assertForbidden();
        $this->get('/admin/users')->assertForbidden();$this->get('/admin/tokens')->assertForbidden();
        $export=$this->get('/admin/leads/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('Visible customer',$export);$this->assertStringNotContainsString('Hidden customer',$export);
    }

    public function test_lead_edits_record_history_and_prevent_sales_assignment_spoofing(): void
    {
        $sales=$this->person('sales');$other=$this->person('sales');
        $this->actingAs($sales)->post('/admin/leads',['name'=>'New lead','source'=>'manual','stage'=>'new','priority'=>'normal','value'=>2000,'owner_id'=>$other->id])->assertRedirect();
        $lead=Lead::whereName('New lead')->firstOrFail();$this->assertSame($sales->id,$lead->owner_id);
        $this->patch('/admin/leads/'.$lead->id.'/stage',['stage'=>'won'])->assertRedirect();
        $this->post('/admin/leads/'.$lead->id.'/activities',['type'=>'call','body'=>'Called and confirmed'])->assertRedirect();
        $this->assertDatabaseHas('lead_activities',['lead_id'=>$lead->id,'type'=>'call','body'=>'Called and confirmed']);
        $this->assertDatabaseHas('audit_logs',['action'=>'lead.stage_changed','subject_id'=>$lead->id]);
    }

    public function test_token_issuance_is_per_user_encrypted_and_admin_only(): void
    {
        $admin=$this->person();$customer=$this->person('user');$pending=$this->person('user','pending');
        $this->actingAs($admin)->post('/admin/tokens',['user_id'=>$pending->id,'name'=>'Member'])->assertSessionHasErrors('token');
        $response=$this->post('/admin/tokens',['user_id'=>$customer->id,'name'=>'Member','expires_at'=>now()->addYear()->format('Y-m-d H:i:s'),'max_uses'=>3])->assertSessionHas('issued_token');
        $plain=session('issued_token');$token=AccessToken::firstOrFail();
        $this->assertSame(hash('sha256',$plain),$token->token_hash);
        $this->assertSame($plain,$token->token_ciphertext);
        $this->assertNotSame($plain,DB::table('access_tokens')->value('token_ciphertext'));
        $this->assertStringNotContainsString($plain,AuditLog::all()->toJson());
        $this->assertArrayNotHasKey('token_hash',$token->toArray());
        $this->assertSame($customer->id,$token->user_id);
    }

    public function test_token_cannot_be_used_by_another_user_and_revocation_removes_existing_access(): void
    {
        $owner=$this->person('user');$other=$this->person('user');[$token,$plain]=app(TokenService::class)->issue($owner);
        $this->actingAs($other)->postJson('/member/unlock',['token'=>$plain])->assertUnprocessable();
        $this->actingAs($owner)->postJson('/member/unlock',['token'=>$plain])->assertOk()->assertSessionHas('member_token_id',$token->id);
        Storage::fake('local');Storage::disk('local')->put('skills/30-day-content-calendar.md','# Authorized example');
        $this->getJson('/member/skill/30-day-content-calendar?copy=1')->assertOk()->assertJsonPath('prompt','# Authorized example');
        $token->update(['revoked_at'=>now()]);
        $this->getJson('/member/skill/30-day-content-calendar?copy=1')->assertForbidden();
    }

    public function test_expired_tokens_and_redemption_limits_are_enforced(): void
    {
        $user=$this->person('user');[$token,$plain]=app(TokenService::class)->issue($user,['expires_at'=>now()->subMinute()]);
        $this->actingAs($user)->postJson('/member/unlock',['token'=>$plain])->assertUnprocessable();
        [$limited,$code]=app(TokenService::class)->issue($user,['max_uses'=>1]);
        $this->postJson('/member/unlock',['token'=>$code])->assertOk();
        $this->postJson('/member/unlock',['token'=>$code])->assertUnprocessable();
        $this->assertSame(1,$limited->fresh()->use_count);
    }

    public function test_followups_are_scoped_and_can_be_completed_and_rescheduled(): void
    {
        $sales=$this->person('sales');$other=$this->person('sales');$lead=$this->lead($sales);$foreign=$this->lead($other);
        $this->actingAs($sales)->post('/admin/leads/'.$lead->id.'/follow-ups',['title'=>'Call tomorrow','due_at'=>now()->subHour()->format('Y-m-d H:i:s'),'owner_id'=>$other->id])->assertRedirect();
        $task=FollowUp::firstOrFail();$this->assertSame($sales->id,$task->owner_id);
        $this->get('/admin/follow-ups?filter=overdue')->assertOk()->assertSee('Call tomorrow');
        $this->post('/admin/leads/'.$foreign->id.'/follow-ups',['title'=>'No access','due_at'=>now()->format('Y-m-d H:i:s'),'owner_id'=>$sales->id])->assertForbidden();
        $this->patch('/admin/follow-ups/'.$task->id,['status'=>'done'])->assertRedirect();$this->assertNotNull($task->fresh()->completed_at);
        $this->patch('/admin/follow-ups/'.$task->id,['status'=>'open','due_at'=>now()->addDay()->format('Y-m-d H:i:s')])->assertRedirect();$this->assertNull($task->fresh()->completed_at);
    }

    public function test_archiving_preserves_history_cancels_tasks_and_can_be_restored(): void
    {
        $admin=$this->person();$lead=$this->lead($admin);$lead->activities()->create(['type'=>'note','body'=>'Keep history']);
        $task=$lead->followUps()->create(['owner_id'=>$admin->id,'title'=>'Call','due_at'=>now()->addDay()]);
        $this->actingAs($admin)->delete('/admin/leads/'.$lead->id)->assertRedirect();
        $this->assertSoftDeleted($lead);$this->assertSame('cancelled',$task->fresh()->status);
        $this->post('/admin/leads/'.$lead->id.'/restore')->assertRedirect();$this->assertNotSoftDeleted($lead);
        $this->assertDatabaseHas('lead_activities',['lead_id'=>$lead->id,'body'=>'Keep history']);
    }

    public function test_csv_import_deduplicates_and_export_escapes_formulas(): void
    {
        $admin=$this->person();
        $file=UploadedFile::fake()->createWithContent('leads.csv',"name,email,phone\n=HYPERLINK(test),import@example.test,+66812345678\nDuplicate,import@example.test,+66812345678\n");
        $this->actingAs($admin)->post('/admin/leads/import',['file'=>$file])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('leads',1);
        $csv=$this->get('/admin/leads/export')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK(test)",$csv);$this->assertStringContainsString("'+66812345678",$csv);
        $invalid=UploadedFile::fake()->createWithContent('bad.csv',"name,email\nValid,valid@example.test\nInvalid,not-email\n");
        $this->post('/admin/leads/import',['file'=>$invalid])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('leads',1);
    }

    public function test_admin_cannot_remove_own_privileges_and_suspending_user_revokes_tokens(): void
    {
        $admin=$this->person();$customer=$this->person('user');[$token]=app(TokenService::class)->issue($customer);
        $this->actingAs($admin)->patch('/admin/users/'.$admin->id,['name'=>$admin->name,'email'=>$admin->email,'role'=>'user','status'=>'active'])->assertSessionHasErrors('role');
        $this->patch('/admin/users/'.$customer->id,['name'=>$customer->name,'email'=>$customer->email,'role'=>'user','status'=>'suspended'])->assertRedirect();
        $this->assertNotNull($token->fresh()->revoked_at);
    }

    public function test_legacy_boolean_session_does_not_grant_member_access(): void
    {
        $this->withSession(['cashflow_unlocked'=>true])->getJson('/member/skill/30-day-content-calendar?copy=1')->assertForbidden();
    }

    public function test_members_only_see_their_own_tokens_and_profile_updates_sync_their_lead(): void
    {
        $owner=$this->person('user');$other=$this->person('user');
        [$mine,$code]=app(TokenService::class)->issue($owner);[$foreign,$foreignCode]=app(TokenService::class)->issue($other);
        $lead=$this->lead($owner,['user_id'=>$owner->id,'notes'=>'Internal CRM note']);
        $this->actingAs($owner)->get('/account')->assertOk()->assertSee($code)->assertDontSee($foreignCode)->assertHeader('Cache-Control','no-store, private');
        $this->patch('/account',['name'=>'Updated name','phone'=>'0811111111','company'=>'Updated company','role'=>'admin','status'=>'suspended','notes'=>'Untrusted'])->assertRedirect();
        $this->assertSame('user',$owner->fresh()->role);$this->assertSame('active',$owner->fresh()->status);
        $this->assertSame('Updated name',$lead->fresh()->name);$this->assertSame('Internal CRM note',$lead->fresh()->notes);
    }

    public function test_reassigning_lead_moves_open_followups_to_new_owner(): void
    {
        $admin=$this->person();$first=$this->person('sales');$second=$this->person('sales');$lead=$this->lead($first);
        $task=$lead->followUps()->create(['owner_id'=>$first->id,'title'=>'Call','due_at'=>now()->addDay()]);
        $this->actingAs($admin)->patch('/admin/leads/'.$lead->id,['name'=>$lead->name,'source'=>'manual','stage'=>'new','priority'=>'normal','value'=>399,'owner_id'=>$second->id])->assertRedirect();
        $this->assertSame($second->id,$task->fresh()->owner_id);
    }

    public function test_admin_links_and_assets_support_xampp_subdirectory(): void
    {
        $admin=$this->person();
        $this->actingAs($admin)->call('GET','http://localhost:88/cashflow-skills/public/admin?probe=1',[],[],[],['SCRIPT_NAME'=>'/cashflow-skills/public/index.php','PHP_SELF'=>'/cashflow-skills/public/index.php','SCRIPT_FILENAME'=>public_path('index.php')])
            ->assertOk()->assertSee('http://localhost:88/cashflow-skills/public/admin/leads',false)->assertSee('http://localhost:88/cashflow-skills/public/build/assets/admin-',false);
    }

    public function test_authentication_rejects_malformed_email_inputs(): void
    {
        $this->postJson('/login',['email'=>['bad'],'password'=>'test'])->assertUnprocessable();
        $this->postJson('/register',['email'=>['bad']])->assertUnprocessable();
    }
}
