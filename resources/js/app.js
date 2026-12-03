// Alpine na versão CSP: funciona com a Content-Security-Policy rígida, sem eval.
// Componentes são registrados com Alpine.data() aqui no JS, nunca com expressões complexas inline no HTML.
import Alpine from '@alpinejs/csp';

// Mesmas regras do servidor (AppServiceProvider: Password::defaults): 8 a 64 caracteres, letra e número.
// Só ajuda quem digita; quem decide é o servidor (inclusive a checagem de senha vazada, que só ele faz).
const SENHA_MIN = 8;
const SENHA_MAX = 64;

const classeDoRequisito = (ok) => (ok ? 'text-ok' : 'text-suave');
const marcaDoRequisito = (ok) => (ok ? '✓' : '○');

// Trocar a senha: lista de requisitos que fica verde enquanto a pessoa digita, e "Mostrar senhas".
Alpine.data('senhaNova', () => ({
    senha: '',
    confirmacao: '',
    mostrar: false,

    get tipo() {
        return this.mostrar ? 'text' : 'password';
    },

    get tamanhoOk() {
        const tamanho = [...this.senha].length;
        return tamanho >= SENHA_MIN && tamanho <= SENHA_MAX;
    },
    get letraOk() {
        return /\p{L}/u.test(this.senha);
    },
    get numeroOk() {
        return /\p{N}/u.test(this.senha);
    },
    get iguaisOk() {
        return this.senha !== '' && this.senha === this.confirmacao;
    },
    get tudoOk() {
        return this.tamanhoOk && this.letraOk && this.numeroOk && this.iguaisOk;
    },

    get classeTamanho() {
        return classeDoRequisito(this.tamanhoOk);
    },
    get classeLetra() {
        return classeDoRequisito(this.letraOk);
    },
    get classeNumero() {
        return classeDoRequisito(this.numeroOk);
    },
    get classeIguais() {
        return classeDoRequisito(this.iguaisOk);
    },
    get marcaTamanho() {
        return marcaDoRequisito(this.tamanhoOk);
    },
    get marcaLetra() {
        return marcaDoRequisito(this.letraOk);
    },
    get marcaNumero() {
        return marcaDoRequisito(this.numeroOk);
    },
    get marcaIguais() {
        return marcaDoRequisito(this.iguaisOk);
    },
}));

// Entrar: o "olho" mostra ou esconde a senha digitada.
Alpine.data('senhaVisivel', () => ({
    mostrar: false,

    get tipo() {
        return this.mostrar ? 'text' : 'password';
    },
    get escondida() {
        return !this.mostrar;
    },
    get rotulo() {
        return this.mostrar ? 'Esconder a senha' : 'Mostrar a senha';
    },

    alternar() {
        this.mostrar = !this.mostrar;
    },
}));

// Botão "Fazer login com o Google": ao tocar, mostra que está abrindo e trava, para não enviar duas vezes no celular.
Alpine.data('botaoGoogle', () => ({
    enviando: false,

    // Voltar do Google pelo botão "voltar" do celular reabre a página da memória: destrava o botão.
    init() {
        window.addEventListener('pageshow', () => {
            this.enviando = false;
        });
    },

    get texto() {
        return this.enviando ? 'Abrindo o Google…' : 'Fazer login com o Google';
    },

    enviar() {
        this.enviando = true;
    },
}));

// ---------------------------------------------------------------- loja
// Dinheiro como se digita ("89,90", "1.234,56") ↔ centavos. Só para mostrar o total: o servidor recalcula tudo.
const centavos = (texto) => {
    let t = String(texto ?? '').replace(/[^\d,.-]/g, '');
    if (t === '') return 0;
    if (t.includes(',')) t = t.replace(/\./g, '').replace(',', '.');
    else if (/\.\d{3}$/.test(t)) t = t.replace(/\./g, '');
    const n = Number.parseFloat(t);
    return Number.isFinite(n) ? Math.round(n * 100) : 0;
};
const paraTexto = (c) => (c / 100).toFixed(2).replace('.', ',');
const reais = (c) => 'R$ ' + (c / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const lerJson = (id) => JSON.parse(document.getElementById(id)?.textContent || '{}');
const semAcento = (t) => String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();

let chave = 0;
const novaChave = () => ++chave;

const NA_MAQUININHA = ['debito', 'credito_vista', 'credito_parcelado'];
const PRECO_CARTAO = ['credito_vista', 'credito_parcelado', 'crediario'];

// Nova venda: peças em linhas, preço preenchido pela forma (Pix ou cartão; na campanha, o preço dela), total ao vivo.
Alpine.data('novaVenda', () => {
    const dados = lerJson('dados-venda');
    const pecas = Object.fromEntries((dados.pecas || []).map((p) => [p.id, p]));

    return {
        itens: (dados.itens || []).map((i) => ({ chave: novaChave(), produto_id: i.produto_id || '', descricao: i.descricao || '',
            quantidade: i.quantidade || 1, preco: i.preco || '' })),
        forma: dados.forma || 'pix',
        desconto: dados.desconto || '',
        pagoAgora: dados.pagoAgora !== false,
        cliente: dados.cliente || '',

        // Evitar cliente repetida: nome novo cujo primeiro nome bate com alguém → "Confira se não é …".
        get parecidas() {
            const digitado = semAcento(this.cliente).trim().replace(/\s+/g, ' ');
            if (digitado.length < 3) return [];
            const todas = dados.clientes || [];
            if (todas.some((n) => semAcento(n) === digitado)) return [];
            const primeiro = digitado.split(' ')[0];
            return todas.filter((n) => semAcento(n).split(' ')[0] === primeiro).slice(0, 3);
        },
        get temParecida() {
            return this.parecidas.length > 0;
        },
        get avisoParecida() {
            return `Cliente nova? Confira se não é ${this.parecidas.join(', ')}. Se for, escolha o nome da lista.`;
        },

        nome(i, campo) {
            return `itens[${i}][${campo}]`;
        },
        semCodigo(i) {
            return !this.itens[i].produto_id;
        },
        precoDe(id) {
            const p = pecas[id];
            if (!p) return null;
            return PRECO_CARTAO.includes(this.forma) ? p.cartao : p.pix;
        },
        escolher(i) {
            const preco = this.precoDe(this.itens[i].produto_id);
            if (preco !== null) this.itens[i].preco = paraTexto(preco);
        },
        mudouForma() {
            this.itens.forEach((_, i) => this.escolher(i));
        },
        fotoDe(i) {
            const p = pecas[this.itens[i].produto_id];
            return (p && p.foto) || null;
        },
        temFoto(i) {
            return Boolean(this.fotoDe(i));
        },
        dica(i) {
            const p = pecas[this.itens[i].produto_id];
            if (!p) return 'Venda sem código: digite a descrição e o preço.';
            const de = p.de ? `de ${reais(p.de)} · ` : '';
            return `${de}Pix ${reais(p.pix)} · cartão ${reais(p.cartao)}`;
        },
        adicionar() {
            this.itens.push({ chave: novaChave(), produto_id: '', descricao: '', quantidade: 1, preco: '' });
        },
        remover(i) {
            this.itens.splice(i, 1);
        },
        get podeRemover() {
            return this.itens.length > 1;
        },
        get temParcelas() {
            return this.forma === 'crediario' || this.forma === 'credito_parcelado';
        },
        get ehCrediario() {
            return this.forma === 'crediario';
        },
        get naMaquininha() {
            return NA_MAQUININHA.includes(this.forma);
        },
        get podePagarAgora() {
            return !this.naMaquininha;
        },
        get textoPagoAgora() {
            return this.ehCrediario ? 'A 1ª parcela já foi paga' : 'A cliente já pagou';
        },
        get total() {
            const bruto = this.itens.reduce((s, i) => s + centavos(i.preco) * (Number.parseInt(i.quantidade, 10) || 1), 0);
            return Math.max(0, bruto - centavos(this.desconto));
        },
        get totalTexto() {
            return reais(this.total);
        },
    };
});

// Nota fiscal: peças em linhas; código que já existe mostra a descrição (não precisa digitar de novo).
Alpine.data('novaNota', () => {
    const dados = lerJson('dados-nota');
    const produtos = Object.fromEntries((dados.produtos || []).map((p) => [p.codigo, p]));

    return {
        itens: (dados.itens || []).map((i) => ({ chave: novaChave(), codigo: i.codigo || '', descricao: i.descricao || '',
            tipo: i.tipo || '', quantidade: i.quantidade || 1, custo: i.custo || '', desconto: i.desconto || '' })),
        pagaPor: dados.pagaPor || 'dono',

        nome(i, campo) {
            return `itens[${i}][${campo}]`;
        },
        existente(i) {
            return Boolean(produtos[String(this.itens[i].codigo).trim()]);
        },
        nova(i) {
            return !this.existente(i);
        },
        dica(i) {
            const p = produtos[String(this.itens[i].codigo).trim()];
            return p ? `Já cadastrada: ${p.descricao}` : 'Peça nova: informe a descrição e o tipo.';
        },
        adicionar() {
            this.itens.push({ chave: novaChave(), codigo: '', descricao: '', tipo: '', quantidade: 1, custo: '', desconto: '' });
        },
        remover(i) {
            this.itens.splice(i, 1);
        },
        get podeRemover() {
            return this.itens.length > 1;
        },
        get daLoja() {
            return this.pagaPor === 'loja';
        },
        get totalTexto() {
            const t = this.itens.reduce((s, i) => s + centavos(i.custo) * (Number.parseInt(i.quantidade, 10) || 1) - centavos(i.desconto), 0);
            return reais(Math.max(0, t));
        },
    };
});

// Lançamento do caixa: a conta de destino só aparece na transferência; a conta some quando é "a pagar".
Alpine.data('lancamento', () => {
    const dados = lerJson('dados-lancamento');

    return {
        categoria: dados.categoria || '',
        situacao: dados.situacao || 'pago',
        get transferencia() {
            return (dados.transferencias || []).includes(this.categoria);
        },
        get naoTransferencia() {
            return !this.transferencia;
        },
        get pago() {
            return this.situacao === 'pago' || this.transferencia;
        },
        get rotuloConta() {
            return this.transferencia ? 'Saiu da conta' : 'Conta';
        },
    };
});

// Foto da peça: reduz e converte no celular antes de enviar (até 1600 px; o redesenho tira a localização e os outros
// dados da câmera) e envia sozinho ao escolher. Se o navegador não conseguir, vai o arquivo original (o servidor confere).
const FOTO_LADO = 1600;
const paraBlob = (canvas, tipo, qualidade) => new Promise((ok) => canvas.toBlob(ok, tipo, qualidade));

Alpine.data('enviarFoto', () => ({
    enviando: false,
    tem: false,

    init() {
        this.tem = this.$el.dataset.tem === '1';
    },
    get rotulo() {
        if (this.enviando) return 'Enviando a foto…';
        return this.tem ? '📷 Trocar foto' : '📷 Adicionar foto';
    },
    async escolher(e) {
        const campo = e.target;
        const arquivo = campo.files && campo.files[0];
        if (!arquivo || this.enviando) return;
        this.enviando = true;
        try {
            const img = await createImageBitmap(arquivo, { imageOrientation: 'from-image' });
            const escala = Math.min(1, FOTO_LADO / Math.max(img.width, img.height));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(img.width * escala);
            canvas.height = Math.round(img.height * escala);
            canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
            let blob = await paraBlob(canvas, 'image/webp', 0.82);
            if (!blob || blob.type !== 'image/webp') blob = await paraBlob(canvas, 'image/jpeg', 0.85);
            if (blob) {
                const nome = blob.type === 'image/webp' ? 'foto.webp' : 'foto.jpg';
                const lista = new DataTransfer();
                lista.items.add(new File([blob], nome, { type: blob.type }));
                campo.files = lista.files;
            }
        } catch {
            // segue com o arquivo original
        }
        campo.form.submit();
    },
}));

// Foto ampliada: qualquer [data-ampliar] abre a janela #foto-ampliada (fecha no ×, no Esc ou tocando fora da foto).
document.addEventListener('click', (e) => {
    const janela = document.getElementById('foto-ampliada');
    if (!janela) return;
    if (e.target === janela) {
        janela.close();
        return;
    }
    const botao = e.target instanceof Element ? e.target.closest('[data-ampliar]') : null;
    if (!botao) return;
    janela.querySelector('img').src = botao.dataset.ampliar;
    janela.querySelector('img').alt = botao.dataset.legenda || 'Foto da peça';
    janela.querySelector('p').textContent = botao.dataset.legenda || '';
    janela.showModal();
});

// Filtros (mês, estoque): escolher já mostra; o botão "Ver" fica só para quem estiver sem JavaScript.
document.querySelectorAll('[data-so-sem-js]').forEach((el) => {
    el.hidden = true;
});
document.addEventListener('change', (e) => {
    const campo = e.target;
    if (campo instanceof HTMLSelectElement && campo.hasAttribute('data-ao-mudar') && campo.form) campo.form.submit();
});

// Busca geral: "/" ou Ctrl+K (⌘K no Mac) em qualquer tela, fora de campo de texto. Na própria busca, só foca o campo.
document.addEventListener('keydown', (e) => {
    const alvo = e.target;
    const digitando = alvo instanceof HTMLElement && (alvo.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(alvo.tagName));
    const atalho = (e.key === '/' && !digitando && !e.ctrlKey && !e.metaKey && !e.altKey)
        || (e.key.toLowerCase() === 'k' && (e.ctrlKey || e.metaKey));
    if (!atalho) return;
    e.preventDefault();
    const campo = document.querySelector('[data-busca-geral]');
    if (campo) {
        campo.focus();
        campo.select();
    } else {
        window.location.href = '/busca';
    }
});

window.Alpine = Alpine;
Alpine.start();
