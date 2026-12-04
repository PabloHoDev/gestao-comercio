<?php

namespace App\Console\Commands;

use App\Services\Loja\Conferencia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Conferência dos registros (só leitura). Roda toda noite pelo agendador e pode ser rodado à mão.
 * Sai com erro (código 1) se alguma verificação de gravidade "erro" falhar; "atenção" não falha o comando.
 * No log vai só a contagem por verificação, nunca o detalhe (LGPD).
 */
class Conferir extends Command
{
    protected $signature = 'loja:conferir';

    protected $description = 'Confere se os registros da loja fecham (vendas, parcelas, pagamentos, estoque, caixa e auditoria)';

    public function handle(): int
    {
        $verificacoes = Conferencia::rodar();

        foreach ($verificacoes as $v) {
            if ($v->total === 0) {
                $this->line("  ✓ {$v->titulo}");

                continue;
            }
            $marca = $v->gravidade === 'erro' ? '✗' : '!';
            $this->line("  {$marca} {$v->titulo}: {$v->total}");
            foreach ($v->itens as $item) {
                $this->line("      - {$item->texto}");
            }
        }

        $resumo = Conferencia::resumo($verificacoes);
        $falhas = collect($verificacoes)->filter(fn ($v) => $v->total > 0)->mapWithKeys(fn ($v) => [$v->codigo => $v->total])->all();

        if ($resumo->erros) {
            Log::warning('Conferência dos registros encontrou erros', $falhas);
            $this->error("{$resumo->erros} verificação(ões) com erro, {$resumo->atencoes} para olhar.");

            return self::FAILURE;
        }
        if ($resumo->atencoes) {
            Log::info('Conferência dos registros: pontos para olhar', $falhas);
        }
        $this->info($resumo->atencoes ? "Nenhum erro; {$resumo->atencoes} ponto(s) para olhar." : 'Tudo confere.');

        return self::SUCCESS;
    }
}
