{{-- Importar nota pelo XML da NF-e: envia o arquivo e abre a nota já preenchida para conferir e lançar. O XML não é guardado. --}}
<x-painel titulo="Importar nota (XML)" aba="estoque" :voltar="route('estoque.notas')">
    <form method="POST" action="{{ route('estoque.notas.importar.ler') }}" enctype="multipart/form-data"
        class="flex flex-col gap-4 rounded-md border border-linha bg-superficie p-4">
        @csrf
        <p class="text-sm text-texto">Envie o arquivo <strong>.xml</strong> da NF-e que o fornecedor mandou (por e-mail ou pelo site dele).
            A nota abre preenchida: confira os códigos, escolha o tipo das peças novas e lance.</p>
        <label class="flex flex-col gap-1">
            <span class="text-sm font-medium text-titulo">Arquivo XML da nota</span>
            <input type="file" name="xml" required accept=".xml,text/xml,application/xml"
                class="w-full rounded-md border border-linha bg-superficie px-3 py-2.5 text-base file:mr-3 file:rounded-md file:border-0 file:bg-primaria file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-white">
            @error('xml')
                <span class="text-sm text-ruim">{{ $message }}</span>
            @enderror
        </label>
        <ul class="list-disc pl-5 text-xs text-suave">
            <li>O código de cada peça vem do fornecedor; troque pelo código da loja, se quiser.</li>
            <li>O fornecedor é achado pelo CNPJ. Se for novo, é cadastrado ao lançar.</li>
            <li>O arquivo não fica guardado: só a nota que você lançar.</li>
        </ul>
        <button type="submit" class="self-start rounded-md bg-primaria px-5 py-3 text-base font-semibold text-white hover:opacity-90">Ler o XML</button>
    </form>
</x-painel>
