<?php
namespace Tests\Feature;
use App\Models\{AnalyticsSetting,PageVisit,User};
use Tests\TestCase;
class AnalyticsTest extends TestCase {
 public function test_tracks_successful_public_pages_without_sensitive_data_and_reuses_visitor(): void {
  $this->withHeaders(['User-Agent'=>'Mozilla/5.0 iPhone Mobile','Referer'=>'https://example.test/private?email=secret'])->get('/?utm_source=facebook&utm_campaign=launch')->assertOk();
  $this->get('/')->assertOk();
  $this->assertDatabaseCount('page_visits',2);
  $a=PageVisit::first();$b=PageVisit::latest('id')->first();
  $this->assertSame($a->visitor_key,$b->visitor_key);$this->assertSame($a->visit_key,$b->visit_key);
  $this->assertSame('facebook',$a->source);$this->assertSame('example.test',$a->referrer_host);$this->assertSame('mobile',$a->device);$this->assertSame('/',$a->path);$this->assertSame('launch',$a->campaign);
  $this->assertArrayNotHasKey('ip',$a->getAttributes());
  $this->get('/skills/results')->assertOk();$this->get('/skill/not-a-real-skill')->assertNotFound();$this->get('/login')->assertOk();$this->assertDatabaseCount('page_visits',2);
 }
 public function test_ignores_staff_bots_and_paused_tracking(): void {
  $this->withHeaders(['User-Agent'=>'Googlebot'])->get('/')->assertOk();$this->assertDatabaseCount('page_visits',0);
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);$this->actingAs($admin)->withHeaders(['User-Agent'=>'Mozilla/5.0'])->get('/');$this->assertDatabaseCount('page_visits',0);
  auth()->logout();AnalyticsSetting::current()->update(['enabled'=>false]);$this->get('/');$this->assertDatabaseCount('page_visits',0);
 }
 public function test_admin_filters_exports_and_settings_are_protected(): void {
  $this->get('/admin/analytics')->assertRedirect(route('login'));
  $sales=User::factory()->create(['role'=>'sales','status'=>'active']);$this->actingAs($sales)->get('/admin/analytics')->assertForbidden();$this->patch('/admin/analytics/settings',['enabled'=>0,'retention_days'=>7])->assertForbidden();$this->get('/admin/analytics/export')->assertForbidden();
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);$this->actingAs($admin);
  PageVisit::create(['visitor_key'=>str_repeat('a',64),'visit_key'=>str_repeat('b',64),'path'=>'/','source'=>'=unsafe','device'=>'mobile','visited_at'=>now()]);
  $this->get('/admin/analytics')->assertOk()->assertSee('=unsafe')->assertSee('จัดการการเก็บสถิติ');
  $this->get('/admin/analytics?device=desktop')->assertOk()->assertDontSee('=unsafe');
  $csv=$this->get('/admin/analytics/export')->assertOk()->streamedContent();
  $this->assertStringContainsString(",/,'=unsafe,,,mobile",$csv);
  $this->patch('/admin/analytics/settings',['enabled'=>0,'retention_days'=>30])->assertRedirect();$this->assertFalse(AnalyticsSetting::current()->enabled);$this->assertDatabaseHas('audit_logs',['action'=>'analytics.settings_updated']);
  $this->patch('/admin/analytics/settings',['enabled'=>1,'retention_days'=>1])->assertSessionHasErrors('retention_days');
  $this->get('/admin/analytics?from=2020-01-01&to=2026-01-01')->assertStatus(422);
 }
 public function test_expired_statistics_are_pruned_by_retention(): void {
  AnalyticsSetting::current()->update(['retention_days'=>30]);
  foreach([now(),now()->subDays(31)] as $date) PageVisit::create(['visitor_key'=>str_repeat('a',64),'visit_key'=>str_repeat('b',64),'path'=>'/','source'=>'direct','device'=>'desktop','visited_at'=>$date]);
  $this->artisan('analytics:prune')->assertSuccessful();$this->assertDatabaseCount('page_visits',1);
 }
}
