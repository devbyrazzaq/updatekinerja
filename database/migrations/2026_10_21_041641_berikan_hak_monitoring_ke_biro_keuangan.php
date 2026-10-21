<?php

use App\Enums\EnumRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Biro Keuangan kini boleh membuka seluruh menu Monitoring untuk memantau seluruh unit
 * kerja di seluruh tahun kerja, seperti pimpinan universitas. Hanya permission lihat
 * yang ditambahkan — mencatat capaian tetap pekerjaan unit kerja — agar hak akses lain
 * yang sudah diatur lewat menu Role & Akses tetap utuh.
 */
return new class extends Migration
{
    /**
     * @var array<int, string>
     */
    private const PERMISSION = [
        'view_page_monitoring_program_kerja',
        'view_page_monitoring_realisasi',
        'view_page_monitoring_pengajuan',
        'view_page_perbandingan_monitoring',
        'view_page_ringkasan_unit_kerja',
    ];

    public function up(): void
    {
        $roleId = $this->roleBiroKeuangan();

        // Instalasi baru belum punya role apa pun; hak aksesnya disusun saat
        // `db:seed` dijalankan.
        if ($roleId === null) {
            return;
        }

        foreach (self::PERMISSION as $nama) {
            DB::table('role_has_permissions')->updateOrInsert([
                'permission_id' => $this->permission($nama),
                'role_id' => $roleId,
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $roleId = $this->roleBiroKeuangan();

        if ($roleId === null) {
            return;
        }

        DB::table('role_has_permissions')
            ->where('role_id', $roleId)
            ->whereIn('permission_id', DB::table('permissions')->whereIn('name', self::PERMISSION)->pluck('id'))
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function roleBiroKeuangan(): ?int
    {
        $id = DB::table('roles')->where('name', EnumRole::BiroKeuangan->value)->where('guard_name', 'web')->value('id');

        return $id === null ? null : (int) $id;
    }

    private function permission(string $nama): int
    {
        $id = DB::table('permissions')->where('name', $nama)->where('guard_name', 'web')->value('id');

        return $id !== null ? (int) $id : (int) DB::table('permissions')->insertGetId([
            'name' => $nama,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
