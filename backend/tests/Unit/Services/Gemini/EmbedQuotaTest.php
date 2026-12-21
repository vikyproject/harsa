<?php

namespace Tests\Unit\Services\Gemini;

use App\Services\Gemini\EmbedQuota;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmbedQuotaTest extends TestCase
{
    public function test_quota_is_persisted_in_the_database_cache(): void
    {
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->bigInteger('expiration')->index();
        });

        try {
            $quota = new EmbedQuota;
            $quota->record(3);

            $this->assertSame(3, $quota->used());
            $this->assertSame(1, DB::table('cache')->count());
        } finally {
            Schema::dropIfExists('cache');
        }
    }
}
