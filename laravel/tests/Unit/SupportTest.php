<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\EnvFile;
use App\Support\Menu;
use Tests\TestCase;

class SupportTest extends TestCase
{
    public function test_env_file_gives_back_what_was_written_and_keeps_the_rest(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($path, "# nota\nSP_A=1\nSP_B=2\n");
        $value = 'a"b\\c #1 $HOME ${SP_A} \\$ çã';
        $this->assertTrue((new EnvFile($path))->write(['SP_B' => $value, 'SP_C' => '']));
        $this->assertSame(['SP_A' => '1', 'SP_B' => $value, 'SP_C' => ''], (new EnvFile($path))->read());
        $this->assertStringStartsWith("# nota\nSP_A=1\n", file_get_contents($path));
        unlink($path);
    }

    public function test_bar_keeps_the_fixed_tabs_and_the_open_page(): void
    {
        $tab = fn (string $id, bool $fixed = false, bool $active = false) => compact('id', 'fixed', 'active');
        $ids = fn (array $bar) => array_column($bar, 'id');
        $few = [$tab('a', active: true), $tab('b')];
        $this->assertSame(['a', 'b'], $ids(Menu::bar($few, [$tab('x')])));
        $many = [...array_map(fn ($i) => $tab("f$i", true), range(1, 5)), $tab('p1'), $tab('p2', active: true)];
        $this->assertSame(['f1', 'f2', 'f3', 'f4', 'f5', 'p2'], $ids(Menu::bar($many, [])));
        $this->assertSame(['f1', 'f2', 'f3', 'f4', 'f5', 'x'], $ids(Menu::bar([...array_slice($many, 0, 6), $tab('p2')], [$tab('x', active: true), $tab('y')])));
    }

    public function test_permissions_by_role(): void
    {
        $can = fn (string $role, string $what) => (new User)->forceFill(['role' => $role])->can($what);
        $this->assertTrue($can('student', 'course.view'));
        $this->assertFalse($can('student', 'course.edit'));
        $this->assertTrue($can('teacher', 'course.edit'));
        $this->assertFalse($can('teacher', 'users.manage'));
        $this->assertTrue($can('admin', 'users.manage'));
        $this->assertSame('AV', (new User)->forceFill(['name' => 'Ana Maria Ventura (aluna)'])->initials());
    }
}
