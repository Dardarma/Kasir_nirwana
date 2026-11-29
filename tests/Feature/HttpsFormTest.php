<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class HttpsFormTest extends TestCase
{
    public function test_local_tunnel_https_is_recognized_for_urls_and_redirects(): void
    {
        Route::get('/_test/scheme', fn (Request $request) => [
            'secure' => $request->isSecure(),
            'delete' => route('kasir.destroy', 29),
            'redirect' => redirect('/kasir/list')->getTargetUrl(),
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'untrusted.example'])
            ->get('http://localhost/_test/scheme')
            ->assertOk()
            ->assertExactJson([
                'secure' => true,
                'delete' => 'https://localhost/kasir/delete/29',
                'redirect' => 'https://localhost/kasir/list',
            ]);
    }

    public function test_production_generates_https_even_when_origin_uses_http(): void
    {
        $this->app->instance('env', 'production');
        (new AppServiceProvider($this->app))->boot();

        Route::get('/_test/redirect', fn () => redirect()->route('login'));

        $this->get('http://localhost/_test/redirect')
            ->assertRedirect('https://localhost/login');

        foreach (['kasir', 'pembelian', 'pemakaian', 'produksi'] as $type) {
            $this->assertStringStartsWith('https://', route($type.'.destroy', 29));
            $this->assertSame('/'.$type.'/delete/29', route($type.'.destroy', 29, false));
        }
    }

    public function test_local_http_login_still_submits_to_same_origin(): void
    {
        $this->get('http://localhost/login')
            ->assertOk()
            ->assertSee('action="/login"', false);

        $this->assertSame('http://localhost/login', route('login.store'));
    }
}
