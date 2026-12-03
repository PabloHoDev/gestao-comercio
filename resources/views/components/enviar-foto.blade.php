{{-- "📷 Adicionar foto" / "Trocar foto" da peça. O componente enviarFoto (resources/js/app.js) reduz e converte a foto no
     celular (até 1600 px, sem a localização da câmera) e envia sozinho ao escolher. Quem confere o arquivo é o servidor. --}}
@props(['produto', 'tem' => false])
<form method="POST" action="{{ route('estoque.foto.salvar', $produto->id) }}" enctype="multipart/form-data" x-data="enviarFoto" data-tem="{{ $tem ? 1 : 0 }}" class="text-sm">
    @csrf
    <label class="inline-flex cursor-pointer items-center gap-1.5 text-primaria underline-offset-4 hover:underline">
        <input type="file" name="foto" accept="image/jpeg,image/png,image/webp,image/*" class="sr-only" x-on:change="escolher">
        <span x-text="rotulo">{{ $tem ? '📷 Trocar foto' : '📷 Adicionar foto' }}</span>
    </label>
</form>
