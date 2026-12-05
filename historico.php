<?php
try {
    $caminhoBanco = __DIR__ . '/compras.db';

    $pdo = new PDO('sqlite:' . $caminhoBanco);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $colsItens = $pdo->query("PRAGMA table_info(itens_lista)")->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('qtd_planejada', $colsItens, true)) {
        $pdo->exec("ALTER TABLE itens_lista ADD COLUMN qtd_planejada REAL NOT NULL DEFAULT 1");
    }
    if (!in_array('qtd_comprada', $colsItens, true)) {
        $pdo->exec("ALTER TABLE itens_lista ADD COLUMN qtd_comprada REAL NOT NULL DEFAULT 0");
    }
    if (!in_array('unidade', $colsItens, true)) {
        $pdo->exec("ALTER TABLE itens_lista ADD COLUMN unidade TEXT NOT NULL DEFAULT 'un'");
    }
    if (!in_array('valor_pago', $colsItens, true)) {
        $pdo->exec("ALTER TABLE itens_lista ADD COLUMN valor_pago REAL NOT NULL DEFAULT 0");
    }
    if (!in_array('status_compra', $colsItens, true)) {
        $pdo->exec("ALTER TABLE itens_lista ADD COLUMN status_compra TEXT NOT NULL DEFAULT 'pendente'");
    }
    if (!in_array('nome_cupom', $colsItens, true)) {
        $pdo->exec("ALTER TABLE itens_lista ADD COLUMN nome_cupom TEXT DEFAULT NULL");
    }
    if (!in_array('icone_pendente', $colsItens, true)) {
        $pdo->exec("ALTER TABLE itens_lista ADD COLUMN icone_pendente INTEGER NOT NULL DEFAULT 0");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS vinculos_catalogo (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        termo_normalizado TEXT NOT NULL UNIQUE,
        catalogo_id INTEGER NOT NULL
    )");

    function normalizarHist(string $s): string {
        $s = mb_strtolower(trim($s), 'UTF-8');
        $s = strtr($s, [
            'á'=>'a','à'=>'a','ã'=>'a','â'=>'a','ä'=>'a',
            'é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
            'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i',
            'ó'=>'o','ò'=>'o','õ'=>'o','ô'=>'o','ö'=>'o',
            'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c'
        ]);
        $s = preg_replace('/[^a-z0-9\s]/', ' ', $s) ?? '';
        $s = preg_replace('/\s+/', ' ', $s) ?? '';
        return trim($s);
    }

    // Associa o item (e variações do cupom) a um ID do catálogo sem alterar o nome do catálogo
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'definir_icone') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $catalogoId = (int)($_POST['catalogo_id'] ?? 0);
        $emojiManual = trim((string)($_POST['emoji_manual'] ?? ''));
        $imagemManual = trim((string)($_POST['imagem_manual'] ?? ''));

        if ($itemId > 0) {
            $stmtItem = $pdo->prepare("SELECT * FROM itens_lista WHERE id = ?");
            $stmtItem->execute([$itemId]);
            $itemRow = $stmtItem->fetch(PDO::FETCH_ASSOC);

            if ($itemRow) {
                $catRow = null;
                if ($catalogoId > 0) {
                    $stmtCat = $pdo->prepare("SELECT id, nome, emoji, imagem_url FROM produtos_catalogo WHERE id = ?");
                    $stmtCat->execute([$catalogoId]);
                    $catRow = $stmtCat->fetch(PDO::FETCH_ASSOC) ?: null;
                }

                $temImg = str_starts_with($imagemManual, 'data:image/');
                $novaImg = $temImg
                    ? $imagemManual
                    : ($catRow['imagem_url'] ?? (!empty($itemRow['imagem_url']) ? $itemRow['imagem_url'] : null));

                $novoEmoji = $emojiManual !== ''
                    ? $emojiManual
                    : ($catRow['emoji'] ?? (!empty($itemRow['emoji']) && $itemRow['emoji'] !== '❓' ? $itemRow['emoji'] : '🛒'));

                $pdo->prepare("
                    UPDATE itens_lista
                    SET produto_id = COALESCE(?, produto_id),
                        emoji = ?,
                        imagem_url = ?,
                        icone_pendente = 0
                    WHERE id = ?
                ")->execute([
                    $catRow ? (int)$catRow['id'] : null,
                    $novoEmoji,
                    $novaImg,
                    $itemId
                ]);

                // Salva múltiplos termos apontando para o mesmo ID do catálogo (sem mexer no nome do catálogo)
                if ($catRow) {
                    $idAlvo = (int)$catRow['id'];
                    $termos = [(string)$itemRow['nome_produto']];
                    if (!empty($itemRow['nome_cupom'])) {
                        foreach (preg_split('/\s*(?:\||,\s*|\s+\+\s+)\s*/', (string)$itemRow['nome_cupom']) as $parte) {
                            if (trim($parte) !== '') $termos[] = trim($parte);
                        }
                    }
                    $stmtVinc = $pdo->prepare("
                        INSERT INTO vinculos_catalogo (termo_normalizado, catalogo_id)
                        VALUES (?, ?)
                        ON CONFLICT(termo_normalizado) DO UPDATE SET catalogo_id = excluded.catalogo_id
                    ");
                    foreach ($termos as $t) {
                        $normT = normalizarHist($t);
                        if ($normT !== '') {
                            $stmtVinc->execute([$normT, $idAlvo]);
                        }
                    }
                }
            }
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    if (isset($_POST['acao']) && $_POST['acao'] === 'excluir_lista') {
        $idLista = (int)($_POST['lista_id'] ?? 0);
        if ($idLista > 0) {
            $pdo->beginTransaction();
            $delItens = $pdo->prepare("DELETE FROM itens_lista WHERE lista_id = :id");
            $delItens->execute([':id' => $idLista]);

            $delLista = $pdo->prepare("DELETE FROM listas WHERE id = :id");
            $delLista->execute([':id' => $idLista]);
            $pdo->commit();
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    $catalogoOpcoes = $pdo->query("SELECT id, nome, emoji FROM produtos_catalogo ORDER BY nome ASC")->fetchAll(PDO::FETCH_ASSOC);
    $sqlListas = $pdo->query("SELECT * FROM listas ORDER BY id DESC");
    $listas = $sqlListas->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    echo "Erro no banco de dados: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    exit;
}

function fmtBrl(float $v): string {
    return 'R$ ' . number_format($v, 2, ',', '.');
}

function fmtQtd(float $q): string {
    $s = rtrim(rtrim(number_format($q, 3, '.', ''), '0'), '.');
    return $s === '' ? '0' : str_replace('.', ',', $s);
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico de Listas - Despensa Virtual</title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; background-color: #f5f7fb; color: #333; margin: 0; padding: 20px; }
        header { background-color: #2e7d32; color: white; padding: 15px; text-align: center; border-radius: 8px; margin-bottom: 20px; }
        .btn-voltar { display: inline-block; background-color: #ffffff; color: #2e7d32; text-decoration: none; padding: 8px 15px; border-radius: 5px; font-weight: bold; margin-bottom: 15px; border: 1px solid #2e7d32; }
        .btn-voltar:hover { background-color: #e8f5e9; }
        .container-historico { max-width: 640px; margin: 0 auto; }
        .card-lista { background: white; border-radius: 8px; padding: 15px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-bottom: 20px; border-left: 5px solid #2e7d32; }
        .card-lista h3 { margin-top: 0; color: #2e7d32; font-size: 16px; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #eee; padding-bottom: 8px; gap: 8px; }
        .data-lista { font-size: 12px; color: #777; font-weight: normal; }

        .subtitulo-bloco {
            margin: 12px 0 6px;
            padding: 5px 8px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .bloco-lista { background: #e8f5e9; color: #1b5e20; }
        .bloco-comprado { background: #e0f2fe; color: #0369a1; }
        .bloco-extra { background: #fef3c7; color: #92400e; }

        ul { list-style: none; padding: 0; margin: 4px 0 10px; }
        li.linha-item {
            padding: 7px 0;
            border-bottom: 1px solid #f0f0f0;
            font-size: 14px;
        }
        li.linha-item:last-child { border-bottom: none; }
        .linha-topo {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .item-esq { display: flex; align-items: center; gap: 8px; min-width: 0; flex-wrap: wrap; }
        .item-dir { text-align: right; white-space: nowrap; font-size: 13px; }
        .item-qtd { color: #64748b; font-size: 12px; display: block; }
        .item-valor { font-weight: 700; color: #1e293b; }
        .badge-pendente { font-size: 11px; color: #94a3b8; font-style: italic; }

        .badge-sem-icone {
            background: #fee2e2;
            color: #b91c1c;
            border: 1px solid #fca5a5;
            border-radius: 999px;
            padding: 2px 7px;
            font-size: 11px;
            font-weight: 700;
        }

        details.box-icone-manual { margin-top: 6px; }
        details.box-icone-manual summary {
            font-size: 11px;
            color: #0284c7;
            cursor: pointer;
            font-weight: 600;
        }
        .form-icone-manual {
            margin-top: 6px;
            padding: 8px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            display: grid;
            gap: 6px;
            font-size: 12px;
        }
        .form-icone-manual .linha-inputs {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
            align-items: center;
        }
        .form-icone-manual input[type="text"],
        .form-icone-manual select {
            padding: 5px 8px;
            border: 1px solid #cbd5e1;
            border-radius: 5px;
            font-size: 12px;
        }
        .form-icone-manual button[type="submit"] {
            background: #0284c7;
            color: #fff;
            border: none;
            border-radius: 5px;
            padding: 6px 10px;
            font-weight: 700;
            cursor: pointer;
            font-size: 12px;
        }

        .resumo-gasto-lista {
            margin-top: 10px;
            padding: 8px 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 13px;
            font-weight: 700;
            color: #1e293b;
        }
        .resumo-gasto-lista strong { color: #2e7d32; font-size: 15px; }

        .vazio { text-align: center; color: #999; font-style: italic; margin-top: 30px; }
        .vazio-bloco { color: #94a3b8; font-size: 12px; font-style: italic; padding: 4px 0 8px; }

        .foto-historico-mini {
            width: 24px;
            height: 24px;
            object-fit: cover;
            border-radius: 4px;
            border: 1px solid #ccc;
            flex-shrink: 0;
        }
        .emoji-mini { font-size: 18px; flex-shrink: 0; }

        .card-acoes {
            display: flex;
            gap: 10px;
            margin-top: 12px;
            padding-top: 10px;
            border-top: 1px solid #f0f0f0;
        }
        .btn-zap {
            flex: 1;
            background-color: #25D366;
            color: white;
            text-decoration: none;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: bold;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            transition: 0.2s;
        }
        .btn-zap:hover { background-color: #1ebe57; }

        .btn-excluir {
            background-color: #ffebee;
            color: #d32f2f;
            border: 1px solid #ffcdd2;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s;
        }
        .btn-excluir:hover { background-color: #ef5350; color: white; }
    </style>
</head>
<body>

<div class="container-historico">
    <a href="compras.html" class="btn-voltar">⬅ Voltar para as Compras</a>
    <a href="sugestoes.php" class="btn-voltar" style="background-color: #0284c7; color: white; border-color: #0284c7;">📊 Ver Previsão de Reposição</a>

    <header>
        <h1>📋 Histórico de Listas Salvas</h1>
        <p>Veja, compartilhe ou gerencie suas listas anteriores</p>
    </header>

    <?php
    $renderLinhaItem = function(array $item, bool $cupomRegistrado, array $catalogoOpcoes, string $emojiPadrao = '🛒'): string {
        $idItem = (int)$item['id'];
        $nome = htmlspecialchars((string)$item['nome_produto'], ENT_QUOTES, 'UTF-8');
        $st = (string)($item['status_compra'] ?? 'pendente');
        $foiComprado = in_array($st, ['comprado', 'parcial'], true) || (float)($item['qtd_comprada'] ?? 0) > 0 || (float)($item['valor_pago'] ?? 0) > 0;
        $qtdC = (float)($item['qtd_comprada'] ?? 0);
        $un = htmlspecialchars((string)($item['unidade'] ?? 'un'), ENT_QUOTES, 'UTF-8');
        $val = (float)($item['valor_pago'] ?? 0);

        $semIcone = (int)($item['icone_pendente'] ?? 0) === 1 || (empty($item['imagem_url']) && (empty($item['emoji']) || $item['emoji'] === '❓'));

        if (!empty($item['imagem_url'])) {
            $visual = '<img src="' . htmlspecialchars((string)$item['imagem_url'], ENT_QUOTES, 'UTF-8') . '" class="foto-historico-mini" alt="">';
        } elseif (!empty($item['emoji']) && $item['emoji'] !== '❓') {
            $visual = '<span class="emoji-mini">' . htmlspecialchars((string)$item['emoji'], ENT_QUOTES, 'UTF-8') . '</span>';
        } else {
            $visual = '<span class="emoji-mini">' . htmlspecialchars($emojiPadrao, ENT_QUOTES, 'UTF-8') . '</span>';
        }

        $badgeSemIcone = $semIcone
            ? '<span class="badge-sem-icone">⚠️ Definir ícone</span>'
            : '';

        if ($foiComprado) {
            $dirHtml = '<span class="item-valor">' . fmtBrl($val) . '</span>'
                     . '<span class="item-qtd">' . fmtQtd($qtdC) . ' ' . $un . ($st === 'parcial' ? ' (parcial)' : '') . '</span>';
        } else {
            $msgPend = $cupomRegistrado ? 'Não veio no cupom' : 'Aguardando cupom';
            $dirHtml = '<span class="badge-pendente">' . htmlspecialchars($msgPend, ENT_QUOTES, 'UTF-8') . '</span>';
        }

        $optionsHtml = '<option value="">-- Vincular a item do catálogo (sem mudar nome) --</option>';
        $prodAtualId = isset($item['produto_id']) ? (int)$item['produto_id'] : 0;
        foreach ($catalogoOpcoes as $op) {
            $opId = (int)$op['id'];
            $sel = $opId === $prodAtualId ? ' selected' : '';
            $opEmoji = htmlspecialchars((string)($op['emoji'] ?? '🛒'), ENT_QUOTES, 'UTF-8');
            $opNome = htmlspecialchars((string)$op['nome'], ENT_QUOTES, 'UTF-8');
            $optionsHtml .= '<option value="' . $opId . '"' . $sel . '>' . $opEmoji . ' ' . $opNome . ' (ID #' . $opId . ')</option>';
        }

        $emojiAtualVal = htmlspecialchars((string)($item['emoji'] ?? ''), ENT_QUOTES, 'UTF-8');

        $editorHtml = '<details class="box-icone-manual">'
            . '<summary>' . ($semIcone ? '➕ Vincular ao catálogo / definir ícone' : '✏️ Alterar vínculo ou ícone') . '</summary>'
            . '<form method="POST" class="form-icone-manual" onsubmit="prepararImagemManual(this)">'
            . '<input type="hidden" name="acao" value="definir_icone">'
            . '<input type="hidden" name="item_id" value="' . $idItem . '">'
            . '<input type="hidden" name="imagem_manual" value="">'
            . '<div class="linha-inputs">'
            . '<select name="catalogo_id" style="flex:1;min-width:210px;">' . $optionsHtml . '</select>'
            . '</div>'
            . '<div class="linha-inputs">'
            . '<input type="text" name="emoji_manual" value="' . ($emojiAtualVal === '❓' ? '' : $emojiAtualVal) . '" placeholder="Ou emoji (ex: 🧀)" style="width:120px;">'
            . '<input type="file" accept="image/*" class="inp-foto-manual" style="max-width:190px;">'
            . '<button type="submit">Salvar vínculo</button>'
            . '</div>'
            . '</form>'
            . '</details>';

        return '<li class="linha-item">'
            . '<div class="linha-topo">'
            . '<div class="item-esq">' . $visual . '<span>' . $nome . '</span>' . $badgeSemIcone . '</div>'
            . '<div class="item-dir">' . $dirHtml . '</div>'
            . '</div>'
            . $editorHtml
            . '</li>';
    };
    ?>

    <?php if (count($listas) > 0): ?>
        <?php foreach ($listas as $lista): ?>
            <?php
            $stmtItens = $pdo->prepare("SELECT * FROM itens_lista WHERE lista_id = :lista_id ORDER BY id ASC");
            $stmtItens->execute([':lista_id' => $lista['id']]);
            $itens = $stmtItens->fetchAll(PDO::FETCH_ASSOC);

            $itensDaLista = [];
            $itensComprados = [];
            $itensExtras = [];
            $totalGastoCalculado = 0.0;
            $cupomRegistrado = (int)($lista['cupom_registrado'] ?? 0) === 1;

            foreach ($itens as $it) {
                $statusCompra = (string)($it['status_compra'] ?? 'pendente');
                $valorPago = (float)($it['valor_pago'] ?? 0);
                $qtdComprada = (float)($it['qtd_comprada'] ?? 0);

                if ($statusCompra === 'extra') {
                    $itensExtras[] = $it;
                    $totalGastoCalculado += $valorPago;
                } elseif (in_array($statusCompra, ['comprado', 'parcial'], true) || $qtdComprada > 0 || $valorPago > 0) {
                    $itensDaLista[] = $it;
                    $itensComprados[] = $it;
                    $totalGastoCalculado += $valorPago;
                } else {
                    $itensDaLista[] = $it;
                }
            }

            $totalExibir = isset($lista['valor_total_cupom']) && $lista['valor_total_cupom'] !== null && (float)$lista['valor_total_cupom'] > 0
                ? (float)$lista['valor_total_cupom']
                : $totalGastoCalculado;

            $dataLista = $lista['data_criacao'] ?? $lista['data_creation'] ?? 'now';
            $dataFormatada = date('d/m/Y H:i', strtotime((string)$dataLista));

            $textoZap = "🛒 *LISTA DE COMPRAS (Lista № {$lista['id']})*\n";
            $textoZap .= "📅 _Criada em: {$dataFormatada}_\n\n";
            foreach ($itensDaLista as $it) {
                $emoji = (!empty($it['emoji']) && $it['emoji'] !== '❓') ? $it['emoji'] : '🛒';
                $marcado = in_array((string)($it['status_compra'] ?? ''), ['comprado', 'parcial'], true) ? 'x' : ' ';
                $textoZap .= "• [{$marcado}] {$emoji} {$it['nome_produto']}\n";
            }
            if (count($itensExtras) > 0) {
                $textoZap .= "\n🧾 *Extras do cupom:*\n";
                foreach ($itensExtras as $ex) {
                    $vEx = fmtBrl((float)($ex['valor_pago'] ?? 0));
                    $emEx = (!empty($ex['emoji']) && $ex['emoji'] !== '❓') ? $ex['emoji'] : '🧾';
                    $textoZap .= "• {$emEx} {$ex['nome_produto']} ({$vEx})\n";
                }
            }
            if ($totalExibir > 0) {
                $textoZap .= "\n💰 *Total gasto:* " . fmtBrl($totalExibir) . "\n";
            }
            $textoZap .= "\n*Enviado pelo Histórico da Despensa Virtual* 🚀";
            $linkZap = "https://api.whatsapp.com/send?text=" . urlencode($textoZap);
            ?>

            <div class="card-lista">
                <h3>
                    <span>Lista № <?php echo (int)$lista['id']; ?></span>
                    <span class="data-lista"><?php echo htmlspecialchars($dataFormatada, ENT_QUOTES, 'UTF-8'); ?></span>
                </h3>

                <div class="subtitulo-bloco bloco-lista">📝 Itens da Lista (<?php echo count($itensDaLista); ?>)</div>
                <?php if (count($itensDaLista) > 0): ?>
                    <ul>
                        <?php foreach ($itensDaLista as $item): ?>
                            <?php echo $renderLinhaItem($item, $cupomRegistrado, $catalogoOpcoes, '🛒'); ?>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <div class="vazio-bloco">Nenhum item na lista.</div>
                <?php endif; ?>

                <div class="subtitulo-bloco bloco-comprado">✅ Comprados da Lista (<?php echo count($itensComprados); ?>)</div>
                <?php if (count($itensComprados) > 0): ?>
                    <ul>
                        <?php foreach ($itensComprados as $item): ?>
                            <?php echo $renderLinhaItem($item, $cupomRegistrado, $catalogoOpcoes, '🛒'); ?>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <div class="vazio-bloco">Nenhum item da lista conciliado no cupom ainda.</div>
                <?php endif; ?>

                <?php if (count($itensExtras) > 0): ?>
                    <div class="subtitulo-bloco bloco-extra">🧾 Itens Extras do Cupom (<?php echo count($itensExtras); ?>)</div>
                    <ul>
                        <?php foreach ($itensExtras as $ex): ?>
                            <?php echo $renderLinhaItem($ex, true, $catalogoOpcoes, '❓'); ?>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php if ($totalExibir > 0): ?>
                    <div class="resumo-gasto-lista">
                        <span>💰 Total gasto no cupom</span>
                        <strong><?php echo fmtBrl($totalExibir); ?></strong>
                    </div>
                <?php endif; ?>

                <div class="card-acoes">
                    <a href="<?php echo htmlspecialchars($linkZap, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="btn-zap">
                        📲 Enviar no WhatsApp
                    </a>

                    <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES, 'UTF-8'); ?>" onsubmit="return confirm('Tem certeza que deseja apagar a Lista № <?php echo (int)$lista['id']; ?> definitivamente?');" style="margin: 0;">
                        <input type="hidden" name="acao" value="excluir_lista">
                        <input type="hidden" name="lista_id" value="<?php echo (int)$lista['id']; ?>">
                        <button type="submit" class="btn-excluir">🗑️ Excluir</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <p class="vazio">Nenhuma lista foi salva ainda.</p>
    <?php endif; ?>
</div>

<script>
document.querySelectorAll('.inp-foto-manual').forEach((inp) => {
    inp.addEventListener('change', (e) => {
        const file = e.target.files && e.target.files[0];
        if (!file) return;
        const form = e.target.closest('form');
        const hidden = form ? form.querySelector('input[name="imagem_manual"]') : null;
        if (!hidden) return;
        const reader = new FileReader();
        reader.onload = (ev) => {
            hidden.value = ev.target.result || '';
        };
        reader.readAsDataURL(file);
    });
});

function prepararImagemManual(form) {
    const inp = form.querySelector('.inp-foto-manual');
    const hidden = form.querySelector('input[name="imagem_manual"]');
    if (inp && inp.files && inp.files[0] && hidden && !hidden.value) {
        alert('Aguarde o carregamento da imagem e clique em Salvar novamente.');
        return false;
    }
    return true;
}
</script>

</body>
</html>