{{-- Monograma do Ateliê Lume (marca fictícia, o mesmo da vitrine-loja): um "L" dentro do círculo, com a estrela de luz.
     Vetorial e inline: herda a cor do texto (currentColor) e não depende de arquivo de imagem. Com titulo, é imagem
     com nome; sem, é decorativo. --}}
@props(['titulo' => null])
<svg viewBox="0 0 100 100" {{ $attributes }} @if ($titulo) role="img" aria-label="{{ $titulo }}" @else aria-hidden="true" @endif>
    <circle cx="50" cy="50" r="45" fill="none" stroke="currentColor" stroke-width="2.5"/>
    <path d="M40 27v44h24" fill="none" stroke="currentColor" stroke-width="7" stroke-linecap="square"/>
    <path d="M33 27h14" stroke="currentColor" stroke-width="3"/>
    <path d="M66 22c.9 6.3 3.6 9 9.9 9.9-6.3.9-9 3.6-9.9 9.9-.9-6.3-3.6-9-9.9-9.9 6.3-.9 9-3.6 9.9-9.9Z" class="fill-detalhe"/>
</svg>
