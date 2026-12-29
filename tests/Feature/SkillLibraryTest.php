<?php

namespace Tests\Feature;

use App\Services\SkillCatalog;
use Tests\TestCase;

class SkillLibraryTest extends TestCase
{
    public function test_assets_and_links_include_the_xampp_subdirectory(): void
    {
        // A query preserves the directory's trailing slash in Laravel's test URL helper.
        $response = $this->call('GET', 'http://localhost:88/cashflow-skills/public/?probe=1', [], [], [], [
            'SCRIPT_NAME' => '/cashflow-skills/public/index.php',
            'PHP_SELF' => '/cashflow-skills/public/index.php',
            'SCRIPT_FILENAME' => public_path('index.php'),
        ]);
        $response->assertOk()
            ->assertSee('http://localhost:88/cashflow-skills/public/css/reference.css', false)
            ->assertSee('http://localhost:88/cashflow-skills/public/images/logo/wizard-icon.png', false)
            ->assertSee('http://localhost:88/cashflow-skills/public/build/assets/', false)
            ->assertSee('http://localhost:88/cashflow-skills/public/skill/30-day-content-calendar', false)
            ->assertSee('name="app-base-url" content="http://localhost:88/cashflow-skills/public"', false);
    }

    public function test_catalog_and_all_artwork_are_available_locally(): void
    {
        $catalog = app(SkillCatalog::class);
        $this->assertCount(1010, $catalog->skills());
        $this->assertCount(30, $catalog->categories());
        $this->assertCount(1010, $catalog->skills()->unique('id'));
        foreach ($catalog->skills() as $skill) {
            $this->assertIsArray($skill['trigger']);
            $this->assertFileExists(public_path($skill['image']));
        }
    }

    public function test_directory_filters_category_search_and_handles_empty_results(): void
    {
        $this->getJson('/skills/results?category=ebook')->assertOk()->assertJsonPath('total', 31);
        $result = $this->getJson('/skills/results?q=30%20Day%20Content%20Calendar')->assertOk();
        $this->assertStringContainsString('30 Day Content Calendar', $result->json('html'));
        $this->getJson('/skills/results?q=zzzz-no-such-skill-zzzz')->assertOk()->assertJsonPath('total', 0)->assertJsonPath('remaining', 0);
    }

    public function test_pagination_returns_distinct_cards_and_correct_remaining_count(): void
    {
        $first = $this->getJson('/skills/results')->assertOk()->assertJsonPath('remaining', 986)->json('html');
        $second = $this->getJson('/skills/results?page=2')->assertOk()->assertJsonPath('remaining', 962)->json('html');
        preg_match_all('~data-skill-id="([^"]+)"~', $first, $a);
        preg_match_all('~data-skill-id="([^"]+)"~', $second, $b);
        $this->assertCount(24, array_unique($a[1]));
        $this->assertSame([], array_intersect(array_unique($a[1]), array_unique($b[1])));
    }

    public function test_details_and_unknown_skills(): void
    {
        $this->get('/skill/30-day-content-calendar')->assertOk()->assertSee('30 Day Content Calendar');
        $this->get('/skill/not-a-real-skill')->assertNotFound();
        $this->getJson('/skills/results?page=-1')->assertUnprocessable();
    }

    public function test_member_access_requires_a_personal_account_and_token(): void
    {
        $this->postJson('/member/unlock', ['token' => 'test-token'])->assertUnauthorized();
        $this->getJson('/member/skill/30-day-content-calendar')->assertForbidden();
    }

    public function test_member_files_are_not_fabricated_when_missing(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $user = \App\Models\User::factory()->create(['status' => 'active']);
        [$token] = app(\App\Services\TokenService::class)->issue($user);
        $this->actingAs($user)->withSession(['cashflow_unlocked' => true, 'member_token_id' => $token->id])->getJson('/member/skill/30-day-content-calendar?copy=1')->assertNotFound();
    }
}
