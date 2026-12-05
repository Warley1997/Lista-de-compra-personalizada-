<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$dbPath = __DIR__ . '/compras.db';

try {
    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA foreign_keys = ON;');

    $colsListas = $pdo->query("PRAGMA table_info(listas)")->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('cupom_registrado', $colsListas, true)) {
        $pdo->exec("ALTER TABLE listas ADD COLUMN cupom_registrado INTEGER NOT NULL DEFAULT 0");
    }
    if (!in_array('mercado', $colsListas, true)) {
        $pdo->exec("ALTER TABLE listas ADD COLUMN mercado TEXT DEFAULT NULL");
    }
    if (!in_array('data_cupom', $colsListas, true)) {
        $pdo->exec("ALTER TABLE listas ADD COLUMN data_cupom TEXT DEFAULT NULL");
    }
    if (!in_array('valor_total_cupom', $colsListas, true)) {
        $pdo->exec("ALTER TABLE listas ADD COLUMN valor_total_cupom REAL DEFAULT NULL");
    }
    if (!in_array('hash_cupom', $colsListas, true)) {
        $pdo->exec("ALTER TABLE listas ADD COLUMN hash_cupom TEXT DEFAULT NULL");
    }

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
    if (!in_array('valor_unitario_pago', $colsItens, true)) {
        $pdo->exec("ALTER TABLE itens_lista ADD COLUMN valor_unitario_pago REAL NOT NULL DEFAULT 0");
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

    // Associa múltiplos nomes/variações de cupom ao ID do catálogo sem alterar o nome do catálogo
    $pdo->exec("CREATE TABLE IF NOT EXISTS vinculos_catalogo (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        termo_normalizado TEXT NOT NULL UNIQUE,
        catalogo_id INTEGER NOT NULL
    )");
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['sucesso' => false, 'mensagem' => 'Erro SQLite: ' . $e->getMessage()]);
    exit;
}

function normalizar(string $s): string
{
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

function tokensChave(string $norm): array
{
    $stop = ['de','da','do','das','dos','com','sem','para','por','em','na','no','kg','g','gr','ml','l','un','und','pct','cx','tipo'];
    $out = [];
    foreach (explode(' ', $norm) as $t) {
        if (mb_strlen($t) >= 2 && !in_array($t, $stop, true)) {
            $out[] = $t;
        }
    }
    return $out;
}

function scoreMatch(string $normA, string $normB): float
{
    if ($normA === '' || $normB === '') return 0.0;
    if ($normA === $normB) return 1.0;
    if (str_contains($normB, $normA) || str_contains($normA, $normB)) return 0.85;

    $a = tokensChave($normA);
    $b = tokensChave($normB);
    if (!$a || !$b) return 0.0;

    $inter = count(array_intersect($a, $b));
    $union = count(array_unique(array_merge($a, $b)));
    $jaccard = $union > 0 ? ($inter / $union) : 0.0;
    similar_text($normA, $normB, $pct);
    return max($jaccard, ($pct / 100.0) * 0.8);
}

function carregarCatalogoMap(PDO $pdo): array
{
    static $map = null;
    if ($map === null) {
        $map = [];
        $stmt = $pdo->query("SELECT id, nome, categoria_id, emoji, imagem_url FROM produtos_catalogo");
        foreach ($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
            $map[(int)$row['id']] = [
                'id' => (int)$row['id'],
                'nome' => (string)$row['nome'],
                'categoria_id' => (int)$row['categoria_id'],
                'emoji' => !empty($row['emoji']) ? (string)$row['emoji'] : null,
                'imagem_url' => !empty($row['imagem_url']) ? (string)$row['imagem_url'] : null,
            ];
        }
    }
    return $map;
}

function carregarVinculosMap(PDO $pdo): array
{
    static $vMap = null;
    if ($vMap === null) {
        $vMap = [];
        $stmt = $pdo->query("SELECT termo_normalizado, catalogo_id FROM vinculos_catalogo");
        foreach ($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
            $vMap[(string)$row['termo_normalizado']] = (int)$row['catalogo_id'];
        }
    }
    return $vMap;
}

function salvarVinculoCatalogo(PDO $pdo, string $termoNorm, int $catalogoId): void
{
    if ($termoNorm === '' || $catalogoId <= 0) return;
    $stmt = $pdo->prepare("
        INSERT INTO vinculos_catalogo (termo_normalizado, catalogo_id)
        VALUES (?, ?)
        ON CONFLICT(termo_normalizado) DO UPDATE SET catalogo_id = excluded.catalogo_id
    ");
    $stmt->execute([$termoNorm, $catalogoId]);
}

function resolverCatalogoPorNome(PDO $pdo, string $nomeLimpo, string $nomeOrig, bool $aprenderMatch = true): ?array
{
    $catalogo = carregarCatalogoMap($pdo);
    if (!$catalogo) return null;

    $vinculos = carregarVinculosMap($pdo);
    $normLimpo = normalizar($nomeLimpo);
    $normOrig = normalizar($nomeOrig);

    // 1. Verifica vínculo já cadastrado (múltiplos nomes apontando para o mesmo ID do catálogo)
    foreach ([$normLimpo, $normOrig] as $t) {
        if ($t !== '' && isset($vinculos[$t])) {
            $catId = $vinculos[$t];
            if (isset($catalogo[$catId])) {
                return $catalogo[$catId];
            }
        }
    }

    // 2. Busca por similaridade no catálogo sem alterar o nome do catálogo
    $alvo = $normLimpo !== '' ? $normLimpo : $normOrig;
    if ($alvo === '') return null;

    $melhor = null;
    $melhorScore = 0.0;

    foreach ($catalogo as $prod) {
        $sc = scoreMatch($alvo, normalizar($prod['nome']));
        if ($sc > $melhorScore) {
            $melhorScore = $sc;
            $melhor = $prod;
        }
    }

    if ($melhor !== null && $melhorScore >= 0.45) {
        if ($aprenderMatch) {
            if ($normLimpo !== '') salvarVinculoCatalogo($pdo, $normLimpo, $melhor['id']);
            if ($normOrig !== '') salvarVinculoCatalogo($pdo, $normOrig, $melhor['id']);
        }
        return $melhor;
    }

    return null;
}

function lerBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') return [];
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}

$acao = $_GET['acao'] ?? ($_POST['acao'] ?? 'pendentes');

try {
    if ($acao === 'pendentes') {
        $pendentes = $pdo->query("
            SELECT l.id, l.data_criacao, l.cupom_registrado, COUNT(i.id) AS total_itens
            FROM listas l
            LEFT JOIN itens_lista i ON i.lista_id = l.id
            WHERE COALESCE(l.cupom_registrado, 0) = 0
            GROUP BY l.id
            ORDER BY l.id DESC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $recentes = $pdo->query("
            SELECT l.id, l.data_criacao, l.mercado, l.valor_total_cupom,
                   COALESCE(l.cupom_registrado, 0) AS cupom_registrado,
                   COUNT(i.id) AS total_itens,
                   SUM(CASE WHEN i.status_compra IN ('comprado', 'parcial', 'extra') THEN 1 ELSE 0 END) AS itens_conciliados
            FROM listas l
            LEFT JOIN itens_lista i ON i.lista_id = l.id
            GROUP BY l.id
            ORDER BY l.id DESC
            LIMIT 15
        ")->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'sucesso' => true,
            'pendentes' => $pendentes,
            'listas' => $recentes,
        ]);
        exit;
    }

    if ($acao === 'conciliar') {
        $body = lerBody();
        $listaId = (int)($body['lista_id'] ?? 0);
        $cupom = $body['cupom'] ?? null;
        if (is_string($cupom)) {
            $cupom = json_decode($cupom, true);
        }

        if ($listaId <= 0 || !is_array($cupom) || !isset($cupom['itens']) || !is_array($cupom['itens'])) {
            http_response_code(400);
            echo json_encode(['sucesso' => false, 'mensagem' => 'Informe uma lista válida e um JSON com array "itens".']);
            exit;
        }

        $stmtL = $pdo->prepare("SELECT * FROM listas WHERE id = ?");
        $stmtL->execute([$listaId]);
        $lista = $stmtL->fetch(PDO::FETCH_ASSOC);
        if (!$lista) {
            http_response_code(404);
            echo json_encode(['sucesso' => false, 'mensagem' => 'Lista não encontrada.']);
            exit;
        }

        $hash = hash('sha256', json_encode($cupom, JSON_UNESCAPED_UNICODE));
        if (!empty($lista['hash_cupom']) && hash_equals((string)$lista['hash_cupom'], $hash)) {
            http_response_code(409);
            echo json_encode(['sucesso' => false, 'mensagem' => 'Este JSON de cupom já foi importado nesta lista.']);
            exit;
        }

        // Agrupa itens do cupom (usando catalogo_id quando vinculado, ou nome normalizado)
        $agrupadosCupom = [];
        $valorTotalCupom = 0.0;

        foreach ($cupom['itens'] as $c) {
            if (!is_array($c)) continue;

            $nomeOrig = trim((string)($c['nome_original'] ?? $c['nome'] ?? 'Item do cupom'));
            $nomeLimpo = trim((string)($c['nome_limpo'] ?? $nomeOrig));
            $qtdC = max(0.001, (float)($c['quantidade'] ?? 1));
            $unC = trim((string)($c['unidade'] ?? 'un')) ?: 'un';

            $vUnit = isset($c['valor_unitario']) ? (float)$c['valor_unitario'] : null;
            $vTot = isset($c['valor_total']) ? (float)$c['valor_total'] : null;

            if ($vTot === null && $vUnit !== null) {
                $vTot = round($vUnit * $qtdC, 2);
            } elseif ($vUnit === null && $vTot !== null) {
                $vUnit = round($vTot / $qtdC, 4);
            } else {
                $vUnit = $vUnit ?? 0.0;
                $vTot = $vTot ?? round($vUnit * $qtdC, 2);
            }

            $valorTotalCupom += $vTot;

            $matchCat = resolverCatalogoPorNome($pdo, $nomeLimpo, $nomeOrig, true);
            $normLimpo = normalizar($nomeLimpo !== '' ? $nomeLimpo : $nomeOrig);
            $normOrig = normalizar($nomeOrig);

            $chaveAgrupamento = $matchCat !== null
                ? 'cat_' . $matchCat['id']
                : ($normLimpo !== '' ? $normLimpo : $normOrig);

            if (!isset($agrupadosCupom[$chaveAgrupamento])) {
                $agrupadosCupom[$chaveAgrupamento] = [
                    'chave' => $chaveAgrupamento,
                    'catalogo_id' => $matchCat['id'] ?? null,
                    'nome_catalogo' => $matchCat['nome'] ?? null,
                    'emoji_catalogo' => $matchCat['emoji'] ?? null,
                    'imagem_catalogo' => $matchCat['imagem_url'] ?? null,
                    'nome_limpo' => $nomeLimpo !== '' ? $nomeLimpo : $nomeOrig,
                    'nomes_originais' => [$nomeOrig],
                    'quantidade' => $qtdC,
                    'unidade' => $unC,
                    'valor_pago' => $vTot,
                ];
            } else {
                $agrupadosCupom[$chaveAgrupamento]['quantidade'] += $qtdC;
                $agrupadosCupom[$chaveAgrupamento]['valor_pago'] = round($agrupadosCupom[$chaveAgrupamento]['valor_pago'] + $vTot, 2);
                if (!in_array($nomeOrig, $agrupadosCupom[$chaveAgrupamento]['nomes_originais'], true)) {
                    $agrupadosCupom[$chaveAgrupamento]['nomes_originais'][] = $nomeOrig;
                }
            }
        }

        $valorTotalCupom = round($valorTotalCupom, 2);

        $stmtItens = $pdo->prepare("SELECT * FROM itens_lista WHERE lista_id = ? AND COALESCE(status_compra, 'pendente') != 'extra'");
        $stmtItens->execute([$listaId]);
        $itensOriginais = $stmtItens->fetchAll(PDO::FETCH_ASSOC);

        $acumuladoLista = [];
        $extrasParaInserir = [];

        foreach ($agrupadosCupom as $grp) {
            $qtdG = round((float)$grp['quantidade'], 3);
            $vTotG = round((float)$grp['valor_pago'], 2);
            $vUnitG = $qtdG > 0 ? round($vTotG / $qtdG, 4) : 0.0;
            $descCupom = implode(' + ', $grp['nomes_originais']);

            $bestId = null;
            $bestScore = 0.0;

            foreach ($itensOriginais as $itemL) {
                $idL = (int)$itemL['id'];
                $prodIdL = isset($itemL['produto_id']) && $itemL['produto_id'] !== null ? (int)$itemL['produto_id'] : null;

                if ($grp['catalogo_id'] !== null && $prodIdL === (int)$grp['catalogo_id']) {
                    $bestId = $idL;
                    $bestScore = 1.0;
                    break;
                }

                $normL = normalizar((string)$itemL['nome_produto']);
                $compAlvo = $grp['nome_catalogo'] ? normalizar($grp['nome_catalogo']) : normalizar($grp['nome_limpo']);

                if ($normL === $compAlvo || str_contains($normL, $compAlvo) || str_contains($compAlvo, $normL)) {
                    $bestId = $idL;
                    $bestScore = 1.0;
                    break;
                }

                $sc = scoreMatch($normL, $compAlvo);
                if ($sc > $bestScore) {
                    $bestScore = $sc;
                    $bestId = $idL;
                }
            }

            if ($bestId !== null && $bestScore >= 0.45) {
                if (!isset($acumuladoLista[$bestId])) {
                    $acumuladoLista[$bestId] = [
                        'produto_id' => $grp['catalogo_id'],
                        'emoji' => $grp['emoji_catalogo'],
                        'imagem_url' => $grp['imagem_catalogo'],
                        'qtd_comprada' => 0.0,
                        'unidade' => $grp['unidade'],
                        'valor_pago' => 0.0,
                        'nomes_cupom' => [],
                    ];
                }
                $acumuladoLista[$bestId]['qtd_comprada'] = round($acumuladoLista[$bestId]['qtd_comprada'] + $qtdG, 3);
                $acumuladoLista[$bestId]['valor_pago'] = round($acumuladoLista[$bestId]['valor_pago'] + $vTotG, 2);
                $acumuladoLista[$bestId]['nomes_cupom'][] = $descCupom;
            } else {
                $temIcone = ($grp['imagem_catalogo'] !== null) || ($grp['emoji_catalogo'] !== null);
                $extrasParaInserir[] = [
                    'produto_id' => $grp['catalogo_id'],
                    'nome_produto' => $grp['nome_catalogo'] ?? $grp['nome_limpo'],
                    'emoji' => $temIcone ? $grp['emoji_catalogo'] : '❓',
                    'imagem_url' => $grp['imagem_catalogo'],
                    'icone_pendente' => $temIcone ? 0 : 1,
                    'qtd_comprada' => $qtdG,
                    'unidade' => $grp['unidade'],
                    'valor_unitario_pago' => $vUnitG,
                    'valor_pago' => $vTotG,
                    'nome_cupom' => $descCupom,
                ];
            }
        }

        $resumo = [
            'casados' => count($acumuladoLista),
            'extras' => count($extrasParaInserir),
            'nao_comprados' => 0,
            'icones_pendentes' => 0,
            'valor_total_cupom' => $valorTotalCupom,
        ];

        $pdo->beginTransaction();

        $pdo->prepare("DELETE FROM itens_lista WHERE lista_id = ? AND status_compra = 'extra'")->execute([$listaId]);
        $pdo->prepare("
            UPDATE itens_lista
            SET qtd_comprada = 0,
                valor_unitario_pago = 0,
                valor_pago = 0,
                status_compra = 'pendente',
                nome_cupom = NULL
            WHERE lista_id = ?
        ")->execute([$listaId]);

        $updItem = $pdo->prepare("
            UPDATE itens_lista
            SET produto_id = COALESCE(produto_id, ?),
                qtd_comprada = ?,
                unidade = ?,
                valor_unitario_pago = ?,
                valor_pago = ?,
                status_compra = ?,
                nome_cupom = ?,
                emoji = COALESCE(emoji, ?),
                imagem_url = COALESCE(imagem_url, ?),
                icone_pendente = ?
            WHERE id = ?
        ");

        foreach ($itensOriginais as $itemL) {
            $idL = (int)$itemL['id'];
            $temVisualAtual = !empty($itemL['imagem_url']) || (!empty($itemL['emoji']) && $itemL['emoji'] !== '❓');
            $matchCat = !$temVisualAtual ? resolverCatalogoPorNome($pdo, (string)$itemL['nome_produto'], '', true) : null;

            $prodIdFallback = $matchCat['id'] ?? null;
            $emojiFallback = $matchCat['emoji'] ?? null;
            $imgFallback = $matchCat['imagem_url'] ?? null;
            $pendenteIcone = ($temVisualAtual || $emojiFallback !== null || $imgFallback !== null) ? 0 : 1;

            if ($pendenteIcone === 1) {
                $resumo['icones_pendentes']++;
            }

            if (!isset($acumuladoLista[$idL])) {
                if ($emojiFallback !== null || $imgFallback !== null || $pendenteIcone !== (int)($itemL['icone_pendente'] ?? 0)) {
                    $pdo->prepare("
                        UPDATE itens_lista
                        SET produto_id = COALESCE(produto_id, ?),
                            emoji = COALESCE(emoji, ?),
                            imagem_url = COALESCE(imagem_url, ?),
                            icone_pendente = ?
                        WHERE id = ?
                    ")->execute([$prodIdFallback, $emojiFallback, $imgFallback, $pendenteIcone, $idL]);
                }
                continue;
            }

            $acc = $acumuladoLista[$idL];
            $qtdC = $acc['qtd_comprada'];
            $vTot = $acc['valor_pago'];
            $vUnit = $qtdC > 0 ? round($vTot / $qtdC, 4) : 0.0;
            $qtdPlan = max(0.001, (float)($itemL['qtd_planejada'] ?? 1));
            $statusCompra = ($qtdC + 0.0001) < $qtdPlan ? 'parcial' : 'comprado';
            $nomeCupomFinal = implode(' | ', array_unique($acc['nomes_cupom']));

            $updItem->execute([
                $acc['produto_id'] ?? $prodIdFallback,
                $qtdC,
                $acc['unidade'],
                $vUnit,
                $vTot,
                $statusCompra,
                $nomeCupomFinal,
                $acc['emoji'] ?? $emojiFallback,
                $acc['imagem_url'] ?? $imgFallback,
                $pendenteIcone,
                $idL
            ]);
        }

        $insExtra = $pdo->prepare("
            INSERT INTO itens_lista (
                lista_id, produto_id, nome_produto, emoji, imagem_url,
                icone_pendente, qtd_planejada, qtd_comprada, unidade,
                valor_unitario_pago, valor_pago, status_compra, nome_cupom
            ) VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, 'extra', ?)
        ");

        foreach ($extrasParaInserir as $ex) {
            if ((int)$ex['icone_pendente'] === 1) {
                $resumo['icones_pendentes']++;
            }
            $insExtra->execute([
                $listaId,
                $ex['produto_id'],
                $ex['nome_produto'],
                $ex['emoji'],
                $ex['imagem_url'],
                $ex['icone_pendente'],
                $ex['qtd_comprada'],
                $ex['unidade'],
                $ex['valor_unitario_pago'],
                $ex['valor_pago'],
                $ex['nome_cupom']
            ]);
        }

        $pdo->prepare("
            UPDATE itens_lista
            SET status_compra = 'nao_comprado'
            WHERE lista_id = ? AND COALESCE(status_compra, 'pendente') = 'pendente'
        ")->execute([$listaId]);

        $stmtNao = $pdo->prepare("SELECT COUNT(*) FROM itens_lista WHERE lista_id = ? AND status_compra = 'nao_comprado'");
        $stmtNao->execute([$listaId]);
        $resumo['nao_comprados'] = (int)$stmtNao->fetchColumn();

        $mercado = trim((string)($cupom['mercado'] ?? ''));
        $dataCupom = trim((string)($cupom['data_compra'] ?? date('Y-m-d')));

        $pdo->prepare("
            UPDATE listas
            SET cupom_registrado = 1,
                mercado = CASE WHEN ? != '' THEN ? ELSE mercado END,
                data_cupom = ?,
                valor_total_cupom = ?,
                hash_cupom = ?
            WHERE id = ?
        ")->execute([
            $mercado,
            $mercado,
            $dataCupom !== '' ? $dataCupom : null,
            $valorTotalCupom,
            $hash,
            $listaId
        ]);

        $pdo->commit();

        echo json_encode([
            'sucesso' => true,
            'mensagem' => "Cupom conciliado na Lista № {$listaId}!",
            'resumo' => $resumo,
        ]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['sucesso' => false, 'mensagem' => 'Ação inválida.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['sucesso' => false, 'mensagem' => 'Erro: ' . $e->getMessage()]);
}