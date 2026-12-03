<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CODE = 'portal.apca.manage';

    public function up(): void
    {
        $now = now();

        DB::table('permissions')->insertOrIgnore([
            'code' => self::CODE,
            'name' => 'Kelola konten Portal APCA',
            'module' => 'Portal APCA',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('permissions')->where('code', self::CODE)->delete();
    }
};
