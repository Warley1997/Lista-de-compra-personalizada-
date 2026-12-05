<?php
$caminhoBanco = __DIR__ . '/compras.db';

$mesesPt = [
    '01' => 'janeiro',
    '02' => 'fevereiro',
    '03' => 'março',
    '04' => 'abril',
    '05' => 'maio',
    '06' => 'junho',
    '07' => 'julho',
    '08' => 'agosto',
    '09' => 'setembro',
    '10' => 'outubro',
    '11' => 'novembro',
    '12' => 'dezembro',
];

function formatarMesAno(string $ym, array $mesesPt): string {
    if (!preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) {
        return $ym;
    }
    $ano = $m[1];
    $mes = $mesesPt[$m[2]] ?? $m[2];
    return "{$mes} de {$ano}";
}

try {
    $pdo = new PDO('sqlite:' . $caminhoBanco);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo->exec("CREATE TABLE IF NOT EXISTS historico_contas (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        conta TEXT NOT NULL,
        referencia TEXT NOT NULL,
        valor REAL NOT NULL,
        data_pagamento TEXT NOT NULL,
        observacao TEXT,
        criado_em DATETIME DEFAULT CURRENT_TIMESTAMP
    );");

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'excluir_conta') {
        $idConta = (int)($_POST['conta_id'] ?? 0);
        if ($idConta > 0) {
            $stmtDel = $pdo->prepare("DELETE FROM historico_contas WHERE id = :id");
            $stmtDel->execute([':id' => $idConta]);
        }
        header("Location: " . $_SERVER['PHP_SELF'] . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
        exit;
    }

    $mensagemStatus = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'adicionar_conta') {
        $contaNova = mb_strtoupper(trim((string)($_POST['conta'] ?? '')), 'UTF-8');
        $refNova = trim((string)($_POST['referencia'] ?? date('Y-m')));
        $valorNova = (float)str_replace(',', '.', preg_replace('/[^\d,.-]/', '', (string)($_POST['valor'] ?? '0')));
        $dataNova = trim((string)($_POST['data_pagamento'] ?? date('Y-m-d')));
        $obsNova = trim((string)($_POST['observacao'] ?? ''));

        if ($contaNova !== '' && $valorNova > 0) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataNova)) {
                $dataNova = date('Y-m-d');
            }
            $stmtIns = $pdo->prepare("INSERT INTO historico_contas
                (conta, referencia, valor, data_pagamento, observacao)
                VALUES (:conta, :referencia, :valor, :data_pagamento, :observacao)");
            $stmtIns->execute([
                ':conta' => $contaNova,
                ':referencia' => $refNova,
                ':valor' => $valorNova,
                ':data_pagamento' => $dataNova,
                ':observacao' => $obsNova !== '' ? $obsNova : null
            ]);
            header("Location: " . $_SERVER['PHP_SELF'] . "?salvo=1");
            exit;
        } else {
            $mensagemStatus = "Preencha a conta e um valor válido.";
        }
    }

    if (isset($_GET['salvo'])) {
        $mensagemStatus = "Pagamento registrado com sucesso!";
    }

    $filtroMesPag = trim((string)($_GET['mes_pag'] ?? ''));
    $filtroConta = trim((string)($_GET['conta'] ?? ''));

    $mesesPagDisponiveis = $pdo->query("
        SELECT DISTINCT substr(data_pagamento, 1, 7) AS mes_ym
        FROM historico_contas
        WHERE data_pagamento IS NOT NULL AND data_pagamento != ''
        ORDER BY mes_ym DESC
    ")->fetchAll(PDO::FETCH_COLUMN);

    $contasDisponiveis = $pdo->query("SELECT DISTINCT conta FROM historico_contas ORDER BY conta ASC")->fetchAll(PDO::FETCH_COLUMN);

    $where = [];
    $params = [];

    if ($filtroMesPag !== '') {
        $where[] = "substr(data_pagamento, 1, 7) = :mes_pag";
        $params[':mes_pag'] = $filtroMesPag;
    }
    if ($filtroConta !== '') {
        $where[] = "conta = :conta";
        $params[':conta'] = $filtroConta;
    }

    $sql = "SELECT * FROM historico_contas";
    if (count($where) > 0) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }
    $sql .= " ORDER BY data_pagamento DESC, id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $registros = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalFiltrado = 0.0;
    $agrupado = [];

    foreach ($registros as $r) {
        $valor = (float)$r['valor'];
        $totalFiltrado += $valor;

        $dataIso = (string)($r['data_pagamento'] ?? date('Y-m-d'));
        $ts = strtotime($dataIso) ?: time();
        $mesKey = date('Y-m', $ts);
        $diaKey = date('Y-m-d', $ts);

        if (!isset($agrupado[$mesKey])) {
            $agrupado[$mesKey] = [
                'titulo' => formatarMesAno($mesKey, $mesesPt),
                'total' => 0.0,
                'qtd' => 0,
                'dias' => []
            ];
        }

        if (!isset($agrupado[$mesKey]['dias'][$diaKey])) {
            $agrupado[$mesKey]['dias'][$diaKey] = [
                'data_br' => date('d/m/Y', $ts),
                'total' => 0.0,
                'itens' => []
            ];
        }

        $agrupado[$mesKey]['total'] += $valor;
        $agrupado[$mesKey]['qtd']++;
        $agrupado[$mesKey]['dias'][$diaKey]['total'] += $valor;
        $agrupado[$mesKey]['dias'][$diaKey]['itens'][] = $r;
    }

} catch (PDOException $e) {
    echo "Erro no banco de dados: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico de Contas - Despensa Virtual</title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; background-color: #f5f7fb; color: #333; margin: 0; padding: 20px; }
        .container { max-width: 740px; margin: 0 auto; }
        header { background-color: #2e7d32; color: white; padding: 16px; text-align: center; border-radius: 8px; margin-bottom: 18px; }
        header h1 { margin: 0 0 6px 0; font-size: 22px; }
        header p { margin: 0; font-size: 14px; opacity: 0.95; }
        .barra-nav { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 16px; }
        .btn-nav { display: inline-block; background-color: #ffffff; color: #2e7d32; text-decoration: none; padding: 8px 14px; border-radius: 6px; font-weight: bold; font-size: 13px; border: 1px solid #2e7d32; }
        .btn-nav:hover { background-color: #e8f5e9; }
        .box-card { background: white; border-radius: 8px; padding: 15px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 16px; }
        .resumo-total { display: flex; justify-content: space-between; align-items: center; border-left: 5px solid #2e7d32; }
        .resumo-valor { font-size: 20px; font-weight: bold; color: #2e7d32; }
        .filtros { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .filtros select, .filtros button, .filtros a { padding: 8px 10px; border-radius: 6px; border: 1px solid #ccc; font-size: 13px; text-decoration: none; }
        .filtros button { background: #2e7d32; color: white; border-color: #2e7d32; font-weight: bold; cursor: pointer; }
        .filtros a { background: #f1f5f9; color: #334155; }

        /* Pasta do Mês */
        details.pasta-mes {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            margin-bottom: 14px;
            border: 1px solid #e2e8f0;
            overflow: hidden;
        }
        details.pasta-mes > summary.resumo-mes {
            list-style: none;
            cursor: pointer;
            padding: 13px 16px;
            background: #f8fafc;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            font-weight: bold;
            color: #1e293b;
            font-size: 15px;
            user-select: none;
        }
        details.pasta-mes > summary.resumo-mes::-webkit-details-marker { display: none; }
        details.pasta-mes > summary.resumo-mes:hover { background: #eef6ee; }
        .mes-dir { display: flex; align-items: center; gap: 10px; font-size: 13px; color: #2e7d32; }
        .mes-qtd { background: #e2e8f0; color: #334155; padding: 2px 8px; border-radius: 12px; font-size: 12px; }
        .conteudo-mes { padding: 10px 14px 14px 14px; }

        /* Dia dentro do Mês */
        details.pasta-dia {
            margin-top: 8px;
            border: 1px solid #edf2f7;
            border-radius: 7px;
            background: #ffffff;
        }
        details.pasta-dia > summary.resumo-dia {
            list-style: none;
            cursor: pointer;
            padding: 10px 12px;
            background: #fcfcfd;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            font-weight: 600;
            color: #334155;
            user-select: none;
        }
        details.pasta-dia > summary.resumo-dia::-webkit-details-marker { display: none; }
        details.pasta-dia > summary.resumo-dia:hover { background: #f1f5f9; }
        .dia-dir { display: flex; align-items: center; gap: 10px; font-size: 13px; color: #2e7d32; font-weight: bold; }
        .lista-dia { padding: 0 12px 6px 12px; }

        .item-conta { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 10px 0; border-bottom: 1px solid #eef2f6; }
        .item-conta:last-child { border-bottom: none; }
        .conta-nome { font-weight: bold; color: #1e293b; font-size: 14px; }
        .conta-meta { font-size: 12px; color: #64748b; margin-top: 2px; }
        .conta-dir { display: flex; align-items: center; gap: 10px; }
        .valor-pago { font-weight: bold; color: #2e7d32; font-size: 14px; white-space: nowrap; }
        .btn-excluir { background-color: #ffebee; color: #d32f2f; border: 1px solid #ffcdd2; padding: 6px 10px; border-radius: 6px; font-size: 12px; font-weight: bold; cursor: pointer; }
        .btn-excluir:hover { background-color: #ef5350; color: white; }
        .form-novo { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px; margin-top: 10px; }
        .form-novo input { padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; }
        .form-novo button { background: #0284c7; color: white; border: none; padding: 9px 12px; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 13px; }
        .alerta { background: #e8f5e9; color: #1b5e20; padding: 10px 14px; border-radius: 6px; margin-bottom: 14px; font-size: 13px; font-weight: bold; }
        .vazio { text-align: center; color: #888; font-style: italic; padding: 20px 0; }
        details.box-avulso summary { cursor: pointer; font-weight: bold; color: #0284c7; font-size: 13px; }
    </style>
</head>
<body>
<div class="container">
    <div class="barra-nav">
        <a href="compras.html" class="btn-nav">⬅ Voltar para as Compras</a>
        <a href="historico.php" class="btn-nav">📋 Histórico de Listas</a>
        <a href="sugestoes.php" class="btn-nav" style="background-color: #0284c7; color: white; border-color: #0284c7;">📊 Previsão de Reposição</a>
    </div>

    <header>
        <h1>💰 Histórico de Contas da Casa</h1>
        <p>Agrupado por mês e dia de pagamento (CEMIG, COPASA, Faculdade, Internet, etc.)</p>
    </header>

    <?php if ($mensagemStatus !== ''): ?>
        <div class="alerta"><?php echo htmlspecialchars($mensagemStatus, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <div class="box-card resumo-total">
        <div>
            <div style="font-size: 13px; color: #64748b;">Total no filtro atual</div>
            <div style="font-size: 12px; color: #94a3b8;"><?php echo count($registros); ?> pagamento(s)</div>
        </div>
        <div class="resumo-valor">R$ <?php echo number_format($totalFiltrado, 2, ',', '.'); ?></div>
    </div>

    <div class="box-card">
        <form method="GET" class="filtros">
            <select name="mes_pag">
                <option value="">Todos os meses</option>
                <?php foreach ($mesesPagDisponiveis as $ym): ?>
                    <option value="<?php echo htmlspecialchars($ym, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $filtroMesPag === $ym ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars(formatarMesAno($ym, $mesesPt), ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="conta">
                <option value="">Todas as contas</option>
                <?php foreach ($contasDisponiveis as $ct): ?>
                    <option value="<?php echo htmlspecialchars($ct, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $filtroConta === $ct ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($ct, ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit">Filtrar</button>
            <a href="historico_contas.php">Limpar</a>
        </form>

        <details class="box-avulso" style="margin-top: 12px;">
            <summary>➕ Registrar pagamento avulso por aqui</summary>
            <form method="POST" class="form-novo">
                <input type="hidden" name="acao" value="adicionar_conta">
                <input type="text" name="conta" placeholder="Ex: CEMIG, COPASA" required>
                <input type="text" name="referencia" value="<?php echo date('Y-m'); ?>" placeholder="Ref. (ex: 2026-12)" required>
                <input type="text" name="valor" placeholder="Valor (ex: 145,90)" required>
                <input type="date" name="data_pagamento" value="<?php echo date('Y-m-d'); ?>" required>
                <input type="text" name="observacao" placeholder="Obs. (opcional)">
                <button type="submit">Salvar</button>
            </form>
        </details>
    </div>

    <?php if (count($agrupado) > 0): ?>
        <?php $indiceMes = 0; ?>
        <?php foreach ($agrupado as $mesKey => $dadosMes): ?>
            <?php $abrirMes = ($indiceMes === 0 || $filtroMesPag !== '') ? ' open' : ''; ?>
            <?php $indiceMes++; ?>

            <details class="pasta-mes"<?php echo $abrirMes; ?>>
                <summary class="resumo-mes">
                    <span>📁 <?php echo htmlspecialchars($dadosMes['titulo'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="mes-dir">
                        <span class="mes-qtd"><?php echo (int)$dadosMes['qtd']; ?></span>
                        <span>R$ <?php echo number_format((float)$dadosMes['total'], 2, ',', '.'); ?></span>
                    </span>
                </summary>

                <div class="conteudo-mes">
                    <?php foreach ($dadosMes['dias'] as $diaKey => $dadosDia): ?>
                        <?php $qtdDia = count($dadosDia['itens']); ?>
                        <details class="pasta-dia" open>
                            <summary class="resumo-dia">
                                <span>📅 <?php echo htmlspecialchars($dadosDia['data_br'], ENT_QUOTES, 'UTF-8'); ?> (<?php echo $qtdDia; ?>)</span>
                                <span class="dia-dir">R$ <?php echo number_format((float)$dadosDia['total'], 2, ',', '.'); ?></span>
                            </summary>

                            <div class="lista-dia">
                                <?php foreach ($dadosDia['itens'] as $reg): ?>
                                    <div class="item-conta">
                                        <div>
                                            <div class="conta-nome"><?php echo htmlspecialchars($reg['conta'], ENT_QUOTES, 'UTF-8'); ?></div>
                                            <div class="conta-meta">
                                                Ref.: <?php echo htmlspecialchars($reg['referencia'], ENT_QUOTES, 'UTF-8'); ?>
                                                <?php if (!empty($reg['observacao'])): ?>
                                                    • <?php echo htmlspecialchars($reg['observacao'], ENT_QUOTES, 'UTF-8'); ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="conta-dir">
                                            <span class="valor-pago">R$ <?php echo number_format((float)$reg['valor'], 2, ',', '.'); ?></span>
                                            <form method="POST" onsubmit="return confirm('Excluir este lançamento do histórico?');" style="margin: 0;">
                                                <input type="hidden" name="acao" value="excluir_conta">
                                                <input type="hidden" name="conta_id" value="<?php echo (int)$reg['id']; ?>">
                                                <button type="submit" class="btn-excluir">🗑️</button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="box-card">
            <p class="vazio">Nenhuma conta registrada ainda.</p>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
