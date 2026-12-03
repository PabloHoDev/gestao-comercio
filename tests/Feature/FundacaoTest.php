<?php

use Illuminate\Support\Facades\Route;

it('manda quem não entrou para a tela de entrada', function () {
    $this->get('/')->assertRedirect('/entrar');
});

it('abre a tela de entrada com a marca e o formulário de entrada', function () {
    $this->get('/entrar')
        ->assertOk()
        ->assertSee('aria-label="Monograma do Ateliê Lume"', false)
        ->assertSee('Ateliê Lume')
        ->assertSee('Entrar');
});

it('responde a verificação de saúde', function () {
    $this->get('/up')->assertOk();
});

it('manda os cabeçalhos de segurança', function () {
    $resposta = $this->get('/entrar');

    $csp = (string) $resposta->headers->get('Content-Security-Policy');
    expect($csp)->toContain("default-src 'self'")
        ->and($csp)->toContain("frame-ancestors 'none'")
        ->and($csp)->not->toContain('unsafe-eval')
        ->and($csp)->not->toContain('google'); // o login com o Google passa pelo servidor, sem script externo
    $resposta->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

it('com cadeado, pede ao navegador para usar sempre HTTPS', function () {
    $this->get('https://gestao.test/entrar')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    $this->get('http://gestao.test/entrar')->assertHeaderMissing('Strict-Transport-Security');
});

it('o servidor manda http:// para https:// (menos a validação do certificado)', function () {
    $htaccess = file_get_contents(public_path('.htaccess'));

    expect($htaccess)->toContain('RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]')
        ->and($htaccess)->toContain('RewriteCond %{REQUEST_URI} !^/\.well-known/');
});

it('não aparece no Google', function () {
    expect(file_get_contents(public_path('robots.txt')))->toContain('Disallow: /');
});

it('é instalável no celular (manifesto com nome e ícones)', function () {
    $manifesto = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

    expect($manifesto['short_name'])->toBe('Ateliê Lume')
        ->and($manifesto['display'])->toBe('standalone')
        ->and($manifesto['icons'])->toHaveCount(2);
});

it('não expõe a pasta privada por rota: as fotos saem só pelo estoque, com login', function () {
    expect(Route::has('storage.local'))->toBeFalse()
        ->and(Route::has('storage.local.upload'))->toBeFalse();
    $this->get('/storage/pecas/qualquer.webp')->assertNotFound();
});

it('o deploy para se o .env do servidor não estiver em produção ou estiver com a depuração ligada', function () {
    $deploy = file_get_contents(base_path('.cpanel.yml'));

    expect($deploy)->toContain("/bin/grep -q '^APP_ENV=production' \$APP/.env")
        ->and($deploy)->toContain("/bin/grep -q '^APP_DEBUG=false' \$APP/.env");
});
