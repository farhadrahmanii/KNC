<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class HttpsUploadSignatureTest extends TestCase
{
    public function test_https_app_url_makes_the_upload_signature_match_behind_nginx(): void
    {
        config(['app.url' => 'https://mina.example']);

        $request = Request::create('http://mina.example/livewire/upload-file', 'POST');
        $this->assertFalse($request->isSecure());

        $this->app->instance('request', $request);
        $this->app->getProvider(AppServiceProvider::class)->boot();

        $this->assertTrue($request->isSecure());

        $signed = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5));
        $this->assertStringStartsWith('https://mina.example/livewire/upload-file?', $signed);

        $query = parse_url($signed, PHP_URL_QUERY);
        $seenByPhp = Request::create('http://mina.example/livewire/upload-file?'.$query, 'POST');
        $this->assertFalse($seenByPhp->hasValidSignature());

        $seenByPhp->server->set('HTTPS', 'on');
        $this->assertTrue($seenByPhp->hasValidSignature());
    }
}
