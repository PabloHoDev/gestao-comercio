<?php

namespace App\Services\Demo;

/**
 * As peças da demonstração: as mesmas da vitrine-loja (referência LU-…, nome e preço do Pix), para a gestão e a
 * vitrine contarem a mesma história. Gerado a partir de vitrine-loja/src/data/produtos.ts; tudo fictício.
 * As categorias "argolas" e "prata" da vitrine viram o tipo da peça na gestão (brincos, colares…).
 */
final class Catalogo
{
    /** @return list<array{0: string, 1: string, 2: string, 3: int, 4: bool}> referência, nome, tipo, preço do Pix (centavos), disponível no site */
    public static function pecas(): array
    {
        return [
            ['LU-001', 'Brinco gota lisa', 'brincos', 11890, true],
            ['LU-002', 'Brinco ponto de luz 4 mm', 'brincos', 9090, true],
            ['LU-003', 'Brinco coração vazado', 'brincos', 10990, true],
            ['LU-004', 'Brinco pérola com halo cravejado', 'brincos', 13690, true],
            ['LU-005', 'Brinco estrela cravejada', 'brincos', 10090, true],
            ['LU-006', 'Brinco lua crescente', 'brincos', 10990, true],
            ['LU-007', 'Brinco flor de zircônias', 'brincos', 12790, true],
            ['LU-008', 'Brinco gota com pedra azul', 'brincos', 14690, true],
            ['LU-009', 'Argola lisa média, 3 cm', 'brincos', 12790, true],
            ['LU-010', 'Argola fina, 2 cm', 'brincos', 9090, true],
            ['LU-011', 'Argola cravejada pequena', 'brincos', 13690, true],
            ['LU-012', 'Argola torcida grande', 'brincos', 15590, true],
            ['LU-013', 'Argola com pingente de gota', 'brincos', 14690, true],
            ['LU-014', 'Argola dupla entrelaçada', 'brincos', 16490, true],
            ['LU-015', 'Argola tubo larga', 'brincos', 14690, true],
            ['LU-016', 'Argola com pérola', 'brincos', 13690, true],
            ['LU-017', 'Colar ponto de luz, 45 cm', 'colares', 14690, true],
            ['LU-018', 'Colar coração liso, 40 cm', 'colares', 13690, true],
            ['LU-019', 'Colar pérola única, 42 cm', 'colares', 12790, true],
            ['LU-020', 'Colar riviera fina, 38 cm', 'colares', 21090, true],
            ['LU-021', 'Colar medalha com estrela', 'colares', 16490, true],
            ['LU-022', 'Colar gota cravejada', 'colares', 17390, true],
            ['LU-023', 'Colar lua crescente, 45 cm', 'colares', 15590, true],
            ['LU-024', 'Colar flor com pedra verde', 'colares', 18290, true],
            ['LU-025', 'Anel solitário fino', 'aneis', 10990, true],
            ['LU-026', 'Anel meia aliança cravejado', 'aneis', 12790, true],
            ['LU-027', 'Anel coração cravejado', 'aneis', 13690, true],
            ['LU-028', 'Anel aparador liso', 'aneis', 8190, true],
            ['LU-029', 'Anel pedra oval azul', 'aneis', 15590, true],
            ['LU-030', 'Anel trama dupla', 'aneis', 11890, true],
            ['LU-031', 'Anel flor delicada', 'aneis', 11890, true],
            ['LU-032', 'Anel gota com pedra verde', 'aneis', 14690, true],
            ['LU-033', 'Pulseira riviera, 17 cm', 'pulseiras', 20190, true],
            ['LU-034', 'Pulseira elos finos, 18 cm', 'pulseiras', 11890, true],
            ['LU-035', 'Pulseira com pingente de coração', 'pulseiras', 12790, true],
            ['LU-036', 'Bracelete liso aberto', 'pulseiras', 16490, true],
            ['LU-037', 'Pulseira de pérolas', 'pulseiras', 13690, true],
            ['LU-038', 'Pulseira com pingente de estrela', 'pulseiras', 12790, true],
            ['LU-039', 'Bracelete cravejado fino', 'pulseiras', 21090, true],
            ['LU-040', 'Pulseira com pingente de lua', 'pulseiras', 12790, true],
            ['LU-041', 'Conjunto ponto de luz', 'conjuntos', 20190, true],
            ['LU-042', 'Conjunto coração', 'conjuntos', 21990, true],
            ['LU-043', 'Conjunto gota', 'conjuntos', 22890, true],
            ['LU-044', 'Conjunto pérola', 'conjuntos', 21090, true],
            ['LU-045', 'Conjunto estrela', 'conjuntos', 21990, true],
            ['LU-046', 'Conjunto lua crescente', 'conjuntos', 21990, true],
            ['LU-047', 'Conjunto flor', 'conjuntos', 23890, true],
            ['LU-048', 'Conjunto gota com pedra azul', 'conjuntos', 25690, true],
            ['LU-049', 'Brinco ponto de luz, prata 925', 'brincos', 10990, true],
            ['LU-050', 'Argola lisa pequena, prata 925', 'brincos', 11890, true],
            ['LU-051', 'Colar coração, prata 925', 'colares', 16490, true],
            ['LU-052', 'Anel liso, prata 925', 'aneis', 10090, true],
            ['LU-053', 'Pulseira elos finos, prata 925', 'pulseiras', 14690, true],
            ['LU-054', 'Conjunto gota, prata 925', 'conjuntos', 23890, true],
            ['LU-055', 'Brinco estrela, prata 925', 'brincos', 10990, true],
            ['LU-056', 'Anel meia aliança, prata 925', 'aneis', 13690, true],
            ['LU-057', 'Colar gravata com franjas', 'colares', 18290, true],
            ['LU-058', 'Anel tricolor entrelaçado', 'aneis', 13690, false],
        ];
    }
}
