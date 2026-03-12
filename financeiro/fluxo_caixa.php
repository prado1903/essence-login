<?php
declare(strict_types=1);
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../helpers.php';

auth_require();

$pageTitle = 'Fluxo de Caixa Projetado';
$activeKey = 'fin_fluxo';

ob_start();
?>
<section class="card">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <div class="row" style="gap: 20px;">
            <label><input type="radio" name="view" value="dia" checked> Diário</label>
            <label><input type="radio" name="view" value="semana"> Semanal</label>
        </div>
        <h3 id="txtPeriodo">Próximos 30 dias</h3>
    </div>

    <div id="areaFluxo"></div>
</section>

<script>
(function(){
    async function carregarFluxo() {
        const view = document.querySelector('input[name="view"]:checked').value;
        const r = await fetch(`api_fluxo_caixa.php?view=${view}`);
        const j = await r.json();

        let html = `<table class="simple-table">
            <thead>
                <tr>
                    <th>Período</th>
                    <th style="color:#16a34a">Entradas</th>
                    <th style="color:#dc2626">Saídas</th>
                    <th>Saldo do Período</th>
                    <th>Saldo Acumulado</th>
                </tr>
            </thead>
            <tbody>`;

        j.rows.forEach(row => {
            html += `
                <tr>
                    <td>${row.periodo}</td>
                    <td style="color:#16a34a">R$ ${row.entradas.toFixed(2)}</td>
                    <td style="color:#dc2626">R$ ${row.saidas.toFixed(2)}</td>
                    <td>R$ ${row.periodoSaldo.toFixed(2)}</td>
                    <td style="font-weight:800">R$ ${row.acumulado.toFixed(2)}</td>
                </tr>`;
        });

        html += '</tbody></table>';
        document.getElementById('areaFluxo').innerHTML = html;
    }

    document.querySelectorAll('input[name="view"]').forEach(el => el.onchange = carregarFluxo);
    carregarFluxo();
})();
</script>
<?php
$contentHtml = ob_get_clean();
require_once __DIR__ . '/../partials/layout.php';