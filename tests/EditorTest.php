<?php

namespace Phpguard\Laracheck\Tests;

use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Support\Editor;
use Phpguard\Laracheck\Support\Preferences;
use Phpguard\Laracheck\Tests\Support\Payloads;

class EditorTest extends TestCase
{
    public function test_editor_links_for_the_supported_editors(): void
    {
        $this->assertSame('phpstorm://open?file=%2Fsrc%2Fapp%2FModels%2FUser.php&line=12', Editor::link('phpstorm', '/src/app/Models/User.php', 12));
        $this->assertSame('vscode://file/src/my%20app/User.php:12', Editor::link('vscode', 'src/my app/User.php', 12));
        $this->assertSame('cursor://file/src/app/User.php:3', Editor::link('cursor', '/src/app/User.php', 3));
        $this->assertNull(Editor::link('notepad', '/src/a.php', 1));
    }

    public function test_relative_paths_are_resolved_against_the_project_path_of_this_computer(): void
    {
        app()->instance(Preferences::class, new Preferences(editor: 'phpstorm', projectPath: '/Users/dev/shop/'));

        $this->assertSame('phpstorm://open?file=%2FUsers%2Fdev%2Fshop%2Fapp%2FUser.php&line=4', Editor::url('app/User.php', 4));
        $this->assertSame('phpstorm://open?file=%2FUsers%2Fdev%2Fshop%2Fapp%2FUser.php&line=4', Editor::url(base_path('app/User.php'), 4));
    }

    public function test_without_an_editor_there_are_no_links(): void
    {
        app()->instance(Preferences::class, new Preferences);

        $this->assertNull(Editor::url('app/User.php', 4));
    }

    public function test_settings_store_the_editor_and_stack_frames_link_to_it(): void
    {
        $admin = $this->admin();
        $cookie = $this->actingAs($admin)->post('/laracheck/settings', [
            'theme' => 'system', 'locale' => 'en', 'editor' => 'vscode', 'project_path' => '/Users/dev/shop',
        ])->assertRedirect()->getCookie(Preferences::COOKIE);

        $this->store([Payloads::exception(['exception' => ['frames' => [[
            'file' => 'app/Services/OrderService.php', 'line' => 42, 'function' => 'process', 'in_app' => true,
        ]]]])]);

        $this->actingAs($admin)->withCookie(Preferences::COOKIE, $cookie->getValue())
            ->get('/laracheck/issues/'.Issue::sole()->id)
            ->assertOk()
            ->assertSee('vscode://file/Users/dev/shop/app/Services/OrderService.php:42', false);

        $this->actingAs($admin)->withCookie(Preferences::COOKIE, $cookie->getValue())
            ->get('/laracheck/settings')->assertOk()->assertSee('value="/Users/dev/shop"', false);
    }

    public function test_the_default_editor_comes_from_config(): void
    {
        config(['laracheck.editor' => 'phpstorm']);
        $this->store([Payloads::query(['location' => 'app/Http/Controllers/UserController.php:21'])]);

        $this->actingAs($this->admin())->get('/laracheck/queries')
            ->assertOk()->assertSee('phpstorm://open?file=', false);
    }

    public function test_unknown_editors_are_rejected(): void
    {
        $this->actingAs($this->admin())->post('/laracheck/settings', ['theme' => 'system', 'locale' => 'en', 'editor' => 'notepad'])
            ->assertSessionHasErrors('editor');
    }
}
