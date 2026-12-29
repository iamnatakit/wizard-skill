<?php
namespace Tests\Feature;
use App\Models\User;
use App\Services\TokenService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
class DownloadTest extends TestCase {
 public function test_all_download_types_deny_missing_expired_or_foreign_tokens(): void {
  $user=User::factory()->create(['role'=>'user','status'=>'active']);
  $other=User::factory()->create(['role'=>'user','status'=>'active']);
  [$expired]=app(TokenService::class)->issue($user);$expired->update(['expires_at'=>now()->subMinute()]);
  [$foreign]=app(TokenService::class)->issue($other);
  foreach(['/member/skill/30-day-content-calendar','/member/download/pack','/member/download/category/01-content-social-media','/member/download/ebook/ebook-01'] as $url) {
   $this->actingAs($user)->withSession(['cashflow_unlocked'=>true,'member_token_id'=>null])->getJson($url)->assertForbidden();
   $this->withSession(['cashflow_unlocked'=>true,'member_token_id'=>$expired->id])->getJson($url)->assertForbidden();
   $this->withSession(['cashflow_unlocked'=>true,'member_token_id'=>$foreign->id])->getJson($url)->assertForbidden();
  }
 }
 public function test_packages_require_a_valid_personal_token_and_known_download_key(): void {
  Storage::fake('local');
  $this->get('/member/download/pack')->assertForbidden();
  $user=User::factory()->create(['role'=>'user','status'=>'active']);[$token]=app(TokenService::class)->issue($user);
  $this->actingAs($user)->withSession(['cashflow_unlocked'=>true,'member_token_id'=>$token->id]);
  foreach(['downloads/wizard-skill-complete.zip','downloads/category/01-content-social-media.zip','downloads/ebook/ebook-01-claude-skills-beginner-guide.zip','skills/30-day-content-calendar.md'] as $file) Storage::disk('local')->put($file,'Local file fixture');
  $this->get('/member/download/pack')->assertOk()->assertDownload('wizard-skill-complete.zip');
  $this->get('/member/download/category/01-content-social-media')->assertOk()->assertDownload('01-content-social-media.zip');
  $this->get('/member/download/ebook/ebook-01')->assertOk()->assertDownload('ebook-01-claude-skills-beginner-guide.zip');
  $this->get('/member/skill/30-day-content-calendar')->assertOk()->assertDownload('30-day-content-calendar.md');
  $this->get('/member/download/category/unknown')->assertNotFound();
  $this->get('/member/download/ebook/ebook-06')->assertNotFound();
  $this->get('/member/download/pack/other')->assertNotFound();
  $this->get('/member/download/category/02-short-video-reels-tiktok')->assertNotFound();
  $token->update(['revoked_at'=>now()]);$this->get('/member/download/pack')->assertForbidden();
 }
 public function test_download_controls_are_connected_to_specific_local_packages(): void {
  $this->get('/')->assertOk()->assertSee('data-download-type="pack"',false)->assertSee('data-download-key="ebook-05"',false)->assertSee('data-download-key="01-content-social-media"',false);
  $this->get('/skill/30-day-content-calendar')->assertOk()->assertSee('data-download-type="category"',false)->assertSee('data-download-key="01-content-social-media"',false);
 }
}
