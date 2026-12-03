{{-- "Dar baixa" numa parcela (objeto de Recebiveis). Maquininha: pede o valor que caiu (a diferença é a taxa). --}}
<details>
    <summary class="cursor-pointer list-none self-start rounded-md bg-primaria px-3 py-1.5 text-sm font-medium text-white hover:opacity-90">Dar baixa</summary>
    <form method="POST" action="{{ route('receber.baixa', $parcela->id) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
        @csrf
        <label class="flex flex-col gap-1 text-sm">
            <span class="font-medium text-titulo">Data em que recebeu</span>
            <input type="date" name="data" value="{{ $hoje }}" required class="rounded-md border border-linha bg-superficie px-3 py-2 text-base">
        </label>
        <label class="flex flex-col gap-1 text-sm">
            <span class="font-medium text-titulo">{{ $parcela->pagador === 'maquininha' ? 'Valor da venda' : 'Valor recebido' }} (R$)</span>
            <input name="valor" inputmode="decimal" required value="{{ number_format($parcela->falta / 100, 2, ',', '') }}"
                class="rounded-md border border-linha bg-superficie px-3 py-2 text-base tabular-nums">
        </label>
        @if ($parcela->pagador === 'maquininha')
            <label class="flex flex-col gap-1 text-sm sm:col-span-2">
                <span class="font-medium text-titulo">Valor que caiu na conta (R$)</span>
                <input name="liquido" inputmode="decimal" placeholder="Ex.: 90,45" class="rounded-md border border-linha bg-superficie px-3 py-2 text-base tabular-nums">
                <span class="text-xs text-suave">A diferença vira “Taxas da maquininha” no caixa.</span>
            </label>
        @else
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium text-titulo">Forma</span>
                <select name="forma" class="rounded-md border border-linha bg-superficie px-2 py-2 text-base">
                    @foreach (['pix' => 'Pix', 'dinheiro' => 'Dinheiro', 'debito' => 'Débito', 'credito' => 'Crédito', 'outro' => 'Outro'] as $v => $n)
                        <option value="{{ $v }}">{{ $n }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium text-titulo">Conta</span>
                <select name="conta_id" class="rounded-md border border-linha bg-superficie px-2 py-2 text-base">
                    <option value="">Automática</option>
                    @foreach ($contas as $c)
                        <option value="{{ $c->id }}">{{ $c->nome }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <button type="submit" class="self-start rounded-md bg-primaria px-4 py-2 text-sm font-semibold text-white hover:opacity-90 sm:col-span-2">Confirmar a baixa</button>
    </form>
</details>
