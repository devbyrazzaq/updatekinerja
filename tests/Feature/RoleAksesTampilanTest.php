<?php

namespace Tests\Feature;

use App\Filament\Clusters\PengaturanSistem\Pages\PengaturanTema;
use App\Filament\Resources\Roles\Actions\LihatPenggunaRoleAction;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\Pages\ViewRole;
use App\Filament\Resources\Roles\RoleResource;
use App\Models\UnitKerja;
use App\Models\User;
use App\Services\PermissionRegistrar;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Tata letak hak akses role: satu pohon grup menu → menu berkolom CRUD pada form dan
 * detail role, plus aksi "Lihat Pengguna" untuk melihat pemegang role.
 */
class RoleAksesTampilanTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        PermissionRegistrar::syncToDatabase();

        $this->admin = User::factory()->create();
        $this->admin->givePermissionTo('bypass_data_scope');

        $this->actingAs($this->admin);
    }

    /**
     * @return array<string, mixed>
     */
    protected function baris(string $label, ?string $induk = null): array
    {
        $rows = collect(PermissionRegistrar::getPermissionTreeRows());

        $baris = $rows
            ->where('label', $label)
            ->first(fn (array $row): bool => $induk === null
                || in_array($rows->firstWhere('label', $induk)['id'] ?? null, $row['ancestors'], true));

        $this->assertNotNull($baris, "Baris pohon [{$label}] tidak ditemukan.");

        return $baris;
    }

    protected function isiSlideOverPengguna(Role $role, ?string $cari = null): string
    {
        $aksi = TestAction::make(LihatPenggunaRoleAction::getDefaultName())->table($role);

        $komponen = Livewire::test(ListRoles::class)
            ->mountAction($aksi)
            ->assertActionMounted($aksi);

        if ($cari !== null) {
            $komponen->setActionData(['cari' => $cari]);
        }

        $halaman = $komponen->instance();

        return $halaman->getSchema($halaman->getMountedActionSchemaName())->toHtml();
    }

    public function test_form_role_menampilkan_satu_pohon_berkolom_crud(): void
    {
        $role = Role::create(['name' => 'Operator']);

        $this->get(EditRole::getUrl(['record' => $role]))
            ->assertOk()
            ->assertSee('Cari menu atau hak akses...')
            ->assertSeeInOrder(['Menu', 'Lihat', 'Detail', 'Tambah', 'Ubah', 'Hapus', 'Hapus Massal', 'Akses Lainnya', 'Semua']);
    }

    public function test_pohon_mengikuti_grup_menu_sidebar_dan_kolom_crud(): void
    {
        $grup = $this->baris('Manajemen Akses');
        $menu = $this->baris('Role & Akses');

        $this->assertSame('group', $grup['type']);
        $this->assertSame(0, $grup['depth']);
        $this->assertSame([$grup['id']], $menu['ancestors']);
        $this->assertSame(RoleResource::getPermissionName('update'), $menu['cells']['update']['name']);
        $this->assertContains(RoleResource::getPermissionName('create'), $grup['column_keys']['create']);

        $tema = $this->baris('Pengaturan Tema');

        $this->assertSame(PengaturanTema::getPagePermission(), $tema['cells']['view_any']['name']);
        $this->assertNull($tema['cells']['create']);

        $akar = collect(PermissionRegistrar::getPermissionTreeRows())->where('depth', 0)->pluck('label')->values();

        $this->assertSame('Dashboard', $akar->first());
        $this->assertSame(['Pembatasan Data', 'Hak Akses Kustom'], $akar->take(-2)->values()->all());
    }

    public function test_pembatasan_data_berisi_unit_kerja_aktif_sebagai_opsi(): void
    {
        $unit = UnitKerja::create(['name' => 'Biro Keuangan']);
        UnitKerja::create(['name' => 'Unit Lama', 'is_active' => false]);

        $opsi = $this->baris('Biro Keuangan', 'Pembatasan Data');

        $this->assertSame('option', $opsi['type']);
        $this->assertSame(PermissionRegistrar::dataScopePermissionPrefix('unit').$unit->id, $opsi['name']);
        $this->assertFalse(collect(PermissionRegistrar::getPermissionTreeRows())->contains('label', 'Unit Lama'));
    }

    public function test_form_role_terisi_dan_menyimpan_permission_yang_dicentang(): void
    {
        $role = Role::create(['name' => 'Operator']);
        $role->givePermissionTo(RoleResource::getPermissionName('view_any'));

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->assertSchemaStateSet([PermissionRegistrar::FORM_FIELD_NAME => [RoleResource::getPermissionName('view_any')]])
            ->fillForm([PermissionRegistrar::FORM_FIELD_NAME => [
                RoleResource::getPermissionName('view_any'),
                RoleResource::getPermissionName('update'),
                PengaturanTema::getPagePermission(),
                'permission_karangan',
            ]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEqualsCanonicalizing(
            [RoleResource::getPermissionName('view_any'), RoleResource::getPermissionName('update'), PengaturanTema::getPagePermission()],
            $role->fresh()->permissions->pluck('name')->all(),
        );
        $this->assertFalse(Permission::where('name', 'permission_karangan')->exists());
    }

    public function test_role_baru_dapat_dibuat_dengan_hak_aksesnya(): void
    {
        Livewire::test(CreateRole::class)
            ->fillForm([
                'name' => 'Pengelola Tema',
                PermissionRegistrar::FORM_FIELD_NAME => [PengaturanTema::getPagePermission()],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $role = Role::findByName('Pengelola Tema');

        $this->assertSame([PengaturanTema::getPagePermission()], $role->permissions->pluck('name')->all());
    }

    public function test_detail_role_hanya_menampilkan_menu_yang_memiliki_akses(): void
    {
        $role = Role::create(['name' => 'Pengelola Tema']);
        $role->givePermissionTo(PengaturanTema::getPagePermission());

        $rows = collect(PermissionRegistrar::getGrantedPermissionTreeRows($role));

        $this->assertSame(['Pengaturan Sistem', 'Pengaturan Tema'], $rows->pluck('label')->all());

        $this->get(ViewRole::getUrl(['record' => $role]))
            ->assertOk()
            ->assertSee('1 hak akses diberikan.')
            ->assertSee('Pengaturan Tema')
            ->assertDontSee('Role &amp; Akses</span>', false);
    }

    public function test_detail_role_tanpa_hak_akses_memberi_tahu_kosong(): void
    {
        $role = Role::create(['name' => 'Kosong']);

        $this->get(ViewRole::getUrl(['record' => $role]))
            ->assertOk()
            ->assertSee('Belum ada hak akses yang diberikan');
    }

    public function test_lihat_pengguna_menampilkan_pemegang_role_dan_bisa_dicari(): void
    {
        $role = Role::create(['name' => 'Operator']);

        $andi = User::factory()->create(['name' => 'Andi Pratama', 'username' => 'andi']);
        $budi = User::factory()->create(['name' => 'Budi Santoso', 'username' => 'budi']);
        $andi->assignRole($role);
        $budi->assignRole($role);
        User::factory()->create(['name' => 'Citra Bukan Pemegang']);

        $isi = $this->isiSlideOverPengguna($role);

        $this->assertStringContainsString('Andi Pratama', $isi);
        $this->assertStringContainsString('Budi Santoso', $isi);
        $this->assertStringNotContainsString('Citra Bukan Pemegang', $isi);

        $isi = $this->isiSlideOverPengguna($role, 'budi');

        $this->assertStringContainsString('Budi Santoso', $isi);
        $this->assertStringNotContainsString('Andi Pratama', $isi);

        $this->assertStringContainsString('Tidak ada yang cocok', $this->isiSlideOverPengguna($role, 'zzz'));
    }

    public function test_lihat_pengguna_untuk_role_tanpa_pemegang(): void
    {
        $role = Role::create(['name' => 'Belum Dipakai']);

        $this->assertStringContainsString('Belum ada pengguna', $this->isiSlideOverPengguna($role));
    }

    public function test_lihat_pengguna_berupa_slide_over_dan_dijaga_permission_detail(): void
    {
        $role = Role::create(['name' => 'Operator']);
        $aksi = TestAction::make(LihatPenggunaRoleAction::getDefaultName())->table($role);

        Livewire::test(ListRoles::class)
            ->assertActionVisible($aksi)
            ->mountAction($aksi)
            ->assertActionMounted($aksi);

        $this->assertTrue(LihatPenggunaRoleAction::make()->isModalSlideOver());

        $peninjau = User::factory()->create();
        $peninjau->givePermissionTo(RoleResource::getPermissionName('view_any'));

        $this->actingAs($peninjau);

        Livewire::test(ListRoles::class)->assertActionHidden($aksi);
    }
}
