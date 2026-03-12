<?php
declare(strict_types=1);
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/../helpers.php';

auth_require();

$pageTitle = 'Contas Financeiras';
$activeKey = 'financeiro_contas';
$csrf = csrf_token();

ob_start();
?>
<section class="card">
    <form id="formConta">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <div class="flex-row">
            <div class="form-group">
                <label class="label">Nome da Conta</label>
                <input type="text" class="input" name="nome" required placeholder="Ex: Banco do Brasil">
            </div>
            <div class="form-group">
                <label class="label">Tipo</label>
                <select class="input" name="tipo">
                    <option value="BANCO">Banco</option>
                    <option value="CAIXA">Caixa (Dinheiro)</option>
                </select>
            </div>
            <div class="form-group">
                <label class="label">Saldo Inicial</label>
                <input type="number" step="0.01" class="input" name="saldoInicial" value="0.00">
            </div>
            <button type="submit" class="btn btn-primary">Adicionar Conta</button>
        </div>
    </form>
</section>

<section class="card table-container">
    <div id="listaContas"></div>
</section>

<script>
(function(){
    const form = document.getElementById('formConta');
    const lista = document.getElementById('listaContas');

    async function carregar() {
        const r = await fetch('api_contas.php?action=list');
        const j = await r.json();
        
        let html = `<table class="simple-table">
            <thead><tr><th>Nome</th><th>Tipo</th><th>Saldo Inicial</th><th style="width:80px">Ações</th></tr></thead>
            <tbody>`;
        j.rows.forEach(d => {
            html += `<tr>
                <td><strong>${d.nome}</strong></td>
                <td>${d.tipo}</td>
                <td>R$ ${parseFloat(d.saldoInicial).toLocaleString('pt-BR', {minimumFractionDigits:2})}</td>
                <td style="text-align:right">
                    <button class="btn-mini btn-danger" onclick="excluir(${d.id})">Excluir</button>
                </td>
            </tr>`;
        });
        html += '</tbody></table>';
        lista.innerHTML = html;
    }

    form.onsubmit = async (e) => {
        e.preventDefault();
        const fd = new FormData(form);
        await fetch('api_contas.php?action=save', { method: 'POST', body: fd });
        form.reset();
        carregar();
    };

    window.excluir = async (id) => {
        if(!confirm('Excluir esta conta?')) return;
        const fd = new FormData();
        fd.append('id', id);
        fd.append('csrf_token', '<?= $csrf ?>');
        await fetch('api_contas.php?action=delete', { method: 'POST', body: fd });
        carregar();
    };

    carregar();
})();
</script>
<?php
$contentHtml = ob_get_clean();
require_once __DIR__ . '/../partials/layout.php';