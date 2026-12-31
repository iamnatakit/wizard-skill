<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseFoundationTest extends TestCase
{
    public function test_selected_database_is_used_and_schema_is_complete(): void
    {
        $expected = getenv('DB_CONNECTION') ?: 'sqlite';
        $this->assertSame($expected, DB::connection()->getDriverName());
        $this->assertSame($expected === 'sqlite' ? ':memory:' : 'wizard_skill_test', DB::connection()->getDatabaseName());

        foreach ([
            'users', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks',
            'jobs', 'job_batches', 'failed_jobs', 'leads', 'lead_activities',
            'follow_ups', 'access_tokens', 'audit_logs', 'analytics_settings',
            'page_visits', 'shop_settings', 'shop_orders', 'payment_slips',
            'order_emails', 'products', 'promotions', 'payment_channels',
            'ai_settings', 'knowledge_chunks', 'ai_daily_usages',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table: $table");
        }
        $this->assertTrue(Schema::hasColumns('shop_orders', [
            'number', 'bank_reference', 'access_token_id', 'payment_channel_id',
            'product_discount_satang', 'coupon_discount_satang',
        ]));
        $this->assertDatabaseHas('products', ['sku' => 'WIZARD-COMPLETE', 'is_default' => true]);
        $this->assertDatabaseHas('payment_channels', ['type' => 'promptpay', 'active' => false]);
    }
}
