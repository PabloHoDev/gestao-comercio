<?php

namespace App\Services\Loja;

use App\Models\Loja\Produto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Foto da peça.
 * - Enviada pelo app: arquivo no disco "local" (storage/app/private/pecas, fora da pasta pública), nome gerado aqui.
 *   O celular já reduz e converte antes de enviar (tira localização e outros dados da câmera); se o PHP tiver GD,
 *   o servidor ainda regrava a imagem. Só JPEG, PNG ou WebP de verdade (conferido pelo conteúdo, não pelo nome).
 * - Sem foto enviada: a do site da loja pela referência (config loja.fotos_site, lu-xxx-1.webp), se houver.
 * - Sempre servida por rota com login (EstoqueController::foto).
 */
final class Fotos
{
    public const PASTA = 'pecas';

    public const LADO_MAX = 1600;

    /** Maior foto aceita no envio. Regravar no GD usa ~4 bytes por pixel: 24 MP ≈ 96 MB (8000×8000 passava de 250 MB). */
    public const LADO_ENVIO = 6000;

    public const PIXELS_ENVIO = 24_000_000;

    private const TIPOS = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    /** Caminho do arquivo da foto da peça, ou null. */
    public static function arquivo(object $produto): ?string
    {
        if (filled($produto->foto ?? null) && Storage::disk('local')->exists(self::PASTA.'/'.$produto->foto)) {
            return Storage::disk('local')->path(self::PASTA.'/'.$produto->foto);
        }
        $site = self::doSite($produto->ref_site ?? null);

        return $site && is_file($site) ? $site : null;
    }

    public static function tem(object $produto): bool
    {
        return self::arquivo($produto) !== null;
    }

    /** URL da foto (com versão, para o celular não mostrar a antiga depois da troca), ou null. */
    public static function url(object $produto): ?string
    {
        if (! self::tem($produto)) {
            return null;
        }

        return route('estoque.foto', $produto->id).'?v='.substr(md5((string) (($produto->foto ?? null) ?: ($produto->ref_site ?? ''))), 0, 8);
    }

    /** Grava a foto enviada e liga à peça. */
    public static function salvar(Produto $produto, UploadedFile $arquivo): void
    {
        $info = @getimagesize($arquivo->getRealPath());
        if (! $info || ! isset(self::TIPOS[$info[2]])) {
            throw new Recusa('Envie uma foto em JPG, PNG ou WebP.');
        }
        [$largura, $altura] = $info;
        if ($largura < 80 || $altura < 80 || $largura > self::LADO_ENVIO || $altura > self::LADO_ENVIO
            || $largura * $altura > self::PIXELS_ENVIO) {
            throw new Recusa('A foto precisa ter entre 80 e 6.000 pixels de lado (até 24 megapixels).');
        }

        [$bytes, $extensao] = self::regravar($arquivo->getRealPath()) ?? [file_get_contents($arquivo->getRealPath()), self::TIPOS[$info[2]]];
        $nome = Str::uuid7().'.'.$extensao;

        if (! Storage::disk('local')->put(self::PASTA.'/'.$nome, $bytes)) {
            throw new Recusa('Não consegui guardar a foto. Tente de novo.');
        }
        try {
            $produto->forceFill(['foto' => $nome])->save();
        } catch (Throwable $e) {
            Storage::disk('local')->delete(self::PASTA.'/'.$nome);
            throw Recusa::doBanco($e);
        }
    }

    /** Com GD: reduz até LADO_MAX e regrava em WebP (ou JPEG), sem os dados da câmera. Sem GD: null (fica como veio). */
    private static function regravar(string $caminho): ?array
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }
        $img = @imagecreatefromstring((string) file_get_contents($caminho));
        if (! $img) {
            return null;
        }
        $l = imagesx($img);
        $a = imagesy($img);
        $escala = min(1, self::LADO_MAX / max($l, $a));
        if ($escala < 1) {
            $nova = imagescale($img, (int) round($l * $escala), (int) round($a * $escala));
            imagedestroy($img);
            $img = $nova;
        }
        ob_start();
        $webp = function_exists('imagewebp') && imagewebp($img, null, 82);
        if (! $webp) {
            imagejpeg($img, null, 85);
        }
        imagedestroy($img);

        return [(string) ob_get_clean(), $webp ? 'webp' : 'jpg'];
    }

    private static function doSite(?string $ref): ?string
    {
        if (! $ref || ! preg_match('/^'.preg_quote(config('loja.prefixo_ref'), '/').'-\d{3,4}$/i', $ref)) {
            return null;
        }

        return rtrim(config('loja.fotos_site'), '/\\').'/'.Str::lower($ref).'-1.webp';
    }
}
