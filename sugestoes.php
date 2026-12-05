<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

try {
    $caminhoBanco = __DIR__ . '/compras.db';
    $pdo = new PDO('sqlite:' . $caminhoBanco);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1. Cria a tabela de adiamentos de estoque caso não exista
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS estoque_adiamentos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nome_produto TEXT UNIQUE,
            data_adiamento TEXT
        )
    ");

    // 2. Lê adiamentos registrados
    $adiamentos = $pdo->query("SELECT nome_produto, data_adiamento FROM estoque_adiamentos")->fetchAll(PDO::FETCH_KEY_PAIR);

    // 3. Detecta o nome do campo de data da lista
    $colunasInfo = $pdo->query("PRAGMA table_info(listas)")->fetchAll(PDO::FETCH_ASSOC);
    $nomesColunas = array_column($colunasInfo, 'name');
    $colunaData = in_array('data_criacao', $nomesColunas) ? 'data_criacao' : (in_array('data_creation', $nomesColunas) ? 'data_creation' : 'id');

    // 4. Busca histórico de compras
    $sql = "
        SELECT 
            i.nome_produto,
            i.emoji,
            i.imagem_url,
            l.{$colunaData} AS data_lista
        FROM itens_lista i
        JOIN listas l ON i.lista_id = l.id
        ORDER BY i.nome_produto COLLATE NOCASE ASC, l.id ASC
    ";
    $registros = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    $produtos = [];
    foreach ($registros as $row) {
        $nome = trim($row['nome_produto']);
        if (!isset($produtos[$nome])) {
            $produtos[$nome] = [
                'nome' => $nome,
                'emoji' => $row['emoji'] ?: '🛒',
                'imagem_url' => $row['imagem_url'] ?: '',
                'datas' => []
            ];
        }
        $dataTexto = $row['data_lista'];
        $timestamp = (!empty($dataTexto) && strtotime($dataTexto)) ? strtotime($dataTexto) : time();
        $produtos[$nome]['datas'][] = $timestamp;
    }

    $agora = time();
    $analise = [];

    foreach ($produtos as $p) {
        $datas = $p['datas'];
        $totalCompras = count($datas);
        $ultimaData = end($datas);
        $diasDesdeUltima = max(0, round(($agora - $ultimaData) / 86400));

        // Média Ponderada
        $mediaDias = null;
        if ($totalCompras >= 2) {
            $diferencas = [];
            for ($i = 1; $i < $totalCompras; $i++) {
                $diff = ($datas[$i] - $datas[$i - 1]) / 86400;
                if ($diff > 0) $diferencas[] = $diff;
            }
            if (count($diferencas) > 0) {
                $somaPonderada = 0;
                $somaPesos = 0;
                foreach ($diferencas as $idx => $dias) {
                    $peso = $idx + 1;
                    $somaPonderada += ($dias * $peso);
                    $somaPesos += $peso;
                }
                $mediaDias = round($somaPonderada / $somaPesos, 1);
            }
        }

        // Aplica o adiamento proporcional de 50%
        $adiado = false;
        if (isset($adiamentos[$p['nome']]) && $mediaDias > 0) {
            $tsAdiamento = strtotime($adiamentos[$p['nome']]);
            if ($tsAdiamento > $ultimaData) {
                $adiado = true;
                $extensao = round($mediaDias * 0.5);
                $diasDesdeUltima = max(0, $diasDesdeUltima - $extensao);
            }
        }

        $percentual = 0;
        $status = 'sem_historico';
        $diasRestantes = 0;

        if ($mediaDias && $mediaDias > 0) {
            $percentual = min(100, round(($diasDesdeUltima / $mediaDias) * 100));
            $diasRestantes = round($mediaDias - $diasDesdeUltima);

            if ($percentual >= 100) {
                $status = 'urgente';
            } elseif ($percentual >= 80) {
                $status = 'atencao';
            } else {
                $status = 'tranquilo';
            }
        }

        $analise[] = [
            'nome' => $p['nome'],
            'emoji' => $p['emoji'],
            'imagem_url' => $p['imagem_url'],
            'total_compras' => $totalCompras,
            'ultima_compra' => date('d/m/Y', $ultimaData),
            'dias_desde_ultima' => $diasDesdeUltima,
            'media_dias' => $mediaDias,
            'dias_restantes' => $diasRestantes,
            'percentual' => $percentual,
            'status' => $status,
            'adiado' => $adiado
        ];
    }

    usort($analise, function ($a, $b) {
        return $b['percentual'] <=> $a['percentual'];
    });

} catch (PDOException $e) {
    die("Erro no banco de dados: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Previsão de Reposição & Gráficos</title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; background-color: #0f172a; color: #f8fafc; margin: 0; padding: 20px; }
        .container { max-width: 680px; margin: 0 auto; }
        header { text-align: center; margin-bottom: 25px; padding-bottom: 15px; border-bottom: 1px solid #334155; }
        h1 { margin: 0 0 6px; color: #38bdf8; font-size: 22px; }
        p.sub { margin: 0; color: #94a3b8; font-size: 13px; }
        .btn-voltar { display: inline-block; background-color: #1e293b; color: #38bdf8; text-decoration: none; padding: 8px 14px; border-radius: 8px; font-weight: bold; border: 1px solid #334155; margin-bottom: 15px; font-size: 13px; }
        .btn-voltar:hover { background-color: #334155; }

        .card-prod {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 14px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.3);
        }
        .prod-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
        .prod-nome { font-size: 15px; font-weight: bold; display: flex; align-items: center; gap: 8px; }
        .foto-mini { width: 28px; height: 28px; border-radius: 6px; object-fit: cover; border: 1px solid #475569; }

        .badge { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; text-transform: uppercase; }
        .badge-urgente { background: #ef4444; color: #fff; }
        .badge-atencao { background: #f59e0b; color: #fff; }
        .badge-tranquilo { background: #10b981; color: #fff; }
        .badge-sem { background: #475569; color: #cbd5e1; }

        .grafico-container { margin: 12px 0 8px; }
        .barra-fundo {
            background: #0f172a;
            border: 1px solid #334155;
            height: 14px;
            border-radius: 8px;
            overflow: hidden;
        }
        .barra-preenchimento {
            height: 100%;
            border-radius: 8px;
            transition: width 0.4s ease;
        }
        .cor-urgente { background: linear-gradient(90deg, #f97316, #ef4444); }
        .cor-atencao { background: linear-gradient(90deg, #eab308, #f59e0b); }
        .cor-tranquilo { background: linear-gradient(90deg, #10b981, #06b6d4); }
        .cor-sem_historico { background: #475569; }

        .detalhes-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
            margin-top: 10px;
            font-size: 12px;
            color: #94a3b8;
            background: #0f172a;
            padding: 8px 12px;
            border-radius: 8px;
        }
        .detalhes-grid span b { color: #f1f5f9; }

        .botoes-card {
            display: flex;
            gap: 8px;
            margin-top: 12px;
            flex-wrap: wrap;
        }
        .btn-acao {
            padding: 7px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
            border: none;
            transition: 0.2s;
        }
        .btn-add { background: #0284c7; color: #fff; }
        .btn-add:hover { background: #0369a1; }
        .btn-estoque { background: #334155; color: #38bdf8; border: 1px solid #475569; }
        .btn-estoque:hover { background: #475569; color: #fff; }
    </style>
</head>
<body>

<div class="container">
    <a href="compras.html" class="btn-voltar">⬅ Voltar às Compras</a>
    
    <header>
        <h1>📊 Previsão Inteligente de Reposição</h1>
        <p class="sub">Intervalo médio calculado a partir do histórico de listas salvas</p>
    </header>

    <?php if (empty($analise)): ?>
        <p style="text-align: center; color: #64748b;">Nenhum produto cadastrado nas listas anteriores.</p>
    <?php else: ?>
        <?php foreach ($analise as $item): ?>
            <div class="card-prod">
                <div class="prod-header">
                    <div class="prod-nome">
                        <?php if (!empty($item['imagem_url'])): ?>
                            <img src="<?= htmlspecialchars($item['imagem_url']) ?>" class="foto-mini">
                        <?php else: ?>
                            <span style="font-size: 20px;"><?= htmlspecialchars($item['emoji']) ?></span>
                        <?php endif; ?>
                        <span><?= htmlspecialchars($item['nome']) ?></span>
                    </div>

                    <?php if ($item['status'] === 'urgente'): ?>
                        <span class="badge badge-urgente">🔥 Repor Agora (<?= $item['percentual'] ?>%)</span>
                    <?php elseif ($item['status'] === 'atencao'): ?>
                        <span class="badge badge-atencao">⚠️ Perto de Acabar (<?= $item['percentual'] ?>%)</span>
                    <?php elseif ($item['status'] === 'tranquilo'): ?>
                        <span class="badge badge-tranquilo">✅ Em Estoque (<?= $item['percentual'] ?>%)</span>
                    <?php else: ?>
                        <span class="badge badge-sem">ℹ️ Apenas 1 compra</span>
                    <?php endif; ?>
                </div>

                <div class="grafico-container">
                    <div class="barra-fundo">
                        <div class="barra-preenchimento <?= 'cor-' . $item['status'] ?>" style="width: <?= max(4, $item['percentual']) ?>%;"></div>
                    </div>
                </div>

                <div class="detalhes-grid">
                    <span>Média ponderada: <b><?= $item['media_dias'] ? "A cada {$item['media_dias']}d" : "Calculando..." ?></b></span>
                    <span>Último ciclo: <b><?= $item['dias_desde_ultima'] ?>d decorridos</b></span>
                    <span>Previsão: <b>
                        <?php 
                        if ($item['media_dias']) {
                            echo $item['dias_restantes'] <= 0 ? "Atrasado há " . abs($item['dias_restantes']) . "d" : "Acaba em ~{$item['dias_restantes']}d";
                        } else {
                            echo "Mais compras necessárias";
                        }
                        ?>
                    </b></span>
                </div>

                <!-- BOTOES DE AÇÃO EM CADA PRODUTO -->
                <div class="botoes-card">
                    <button class="btn-acao btn-add" onclick="adicionarNaLista('<?= addslashes($item['nome']) ?>')">
                        ➕ Incluir na Lista
                    </button>

                    <button class="btn-acao btn-estoque" onclick="marcarEmEstoque('<?= addslashes($item['nome']) ?>')">
                        📦 Já tenho em Estoque <?= $item['adiado'] ? '(Adiado)' : '' ?>
                    </button>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script>
function adicionarNaLista(nome) {
    let itensPendentes = JSON.parse(localStorage.getItem('itens_sugeridos') || '[]');
    if (!itensPendentes.includes(nome)) {
        itensPendentes.push(nome);
        localStorage.setItem('itens_sugeridos', JSON.stringify(itensPendentes));
    }
    alert('✅ "' + nome + '" marcado para inclusão!');
    window.location.href = 'compras.html';
}

function marcarEmEstoque(nome) {
    fetch('sugestoes_api.php?acao=em_estoque', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ nome_produto: nome })
    })
    .then(res => res.json())
    .then(dados => {
        if (dados.sucesso) {
            alert('📦 "' + nome + '" registrado em estoque! Prazo recalculado.');
            window.location.reload();
        } else {
            alert('Erro: ' + dados.mensagem);
        }
    })
    .catch(err => {
        console.error(err);
        alert('Erro ao conectar ao servidor.');
    });
}
</script>

</body>
</html>