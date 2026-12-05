<?php
header('Content-Type: application/json; charset=utf-8');

try {
    $caminhoBanco = __DIR__ . '/compras.db';
    $pdo = new PDO('sqlite:' . $caminhoBanco);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1. Tabela para registrar adiamentos de estoque
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS estoque_adiamentos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nome_produto TEXT UNIQUE,
            data_adiamento TEXT
        )
    ");

    // 2. Ação de marcar "Em Estoque"
    if (isset($_GET['acao']) && $_GET['acao'] === 'em_estoque') {
        $corpo = json_decode(file_get_contents('php://input'), true);
        $nomeProd = trim($corpo['nome_produto'] ?? '');

        if (!empty($nomeProd)) {
            $stmt = $pdo->prepare("
                INSERT INTO estoque_adiamentos (nome_produto, data_adiamento) 
                VALUES (:nome, datetime('now')) 
                ON CONFLICT(nome_produto) DO UPDATE SET data_adiamento = datetime('now')
            ");
            $stmt->execute([':nome' => $nomeProd]);
            echo json_encode(['sucesso' => true, 'mensagem' => 'Estoque registrado com sucesso!']);
            exit;
        } else {
            echo json_encode(['sucesso' => false, 'mensagem' => 'Produto inválido']);
            exit;
        }
    }

    // 3. Lê adiamentos registrados
    $adiamentos = $pdo->query("SELECT nome_produto, data_adiamento FROM estoque_adiamentos")->fetchAll(PDO::FETCH_KEY_PAIR);

    // 4. Identifica a coluna correta de data
    $colunasInfo = $pdo->query("PRAGMA table_info(listas)")->fetchAll(PDO::FETCH_ASSOC);
    $nomesColunas = array_column($colunasInfo, 'name');
    $colunaData = in_array('data_criacao', $nomesColunas) ? 'data_criacao' : (in_array('data_creation', $nomesColunas) ? 'data_creation' : 'id');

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
    $sugeridos = [];

    foreach ($produtos as $p) {
        $datas = $p['datas'];
        $totalCompras = count($datas);
        if ($totalCompras < 2) continue;

        // Calcula diferenças de dias entre compras consecutivas
        $diferencas = [];
        for ($i = 1; $i < $totalCompras; $i++) {
            $diff = ($datas[$i] - $datas[$i - 1]) / 86400;
            if ($diff > 0) $diferencas[] = $diff;
        }
        if (count($diferencas) === 0) continue;

        // Média Ponderada: dá pesos crescentes às compras mais recentes
        $somaPonderada = 0;
        $somaPesos = 0;
        foreach ($diferencas as $idx => $dias) {
            $peso = $idx + 1; // 1 para o mais antigo, 2, 3... para o mais recente
            $somaPonderada += ($dias * $peso);
            $somaPesos += $peso;
        }
        $mediaDias = round($somaPonderada / $somaPesos, 1);

        $ultimaData = end($datas);
        $diasDesdeUltima = max(0, round(($agora - $ultimaData) / 86400));

      // Ajuste se o usuário marcou "Em Estoque" após a última compra real
        if (isset($adiamentos[$p['nome']])) {
            $tsAdiamento = strtotime($adiamentos[$p['nome']]);
            if ($tsAdiamento > $ultimaData) {
                // Reinicia o ciclo a partir da data em que foi marcado em estoque
                $diasDesdeUltima = max(0, round(($agora - $tsAdiamento) / 86400));
            }
        }

        if ($mediaDias > 0) {
            $percentual = round(($diasDesdeUltima / $mediaDias) * 100);

            // Alerta se atingir 80% ou mais
            if ($percentual >= 80) {
                $sugeridos[] = [
                    'nome' => $p['nome'],
                    'emoji' => $p['emoji'],
                    'imagem_url' => $p['imagem_url'],
                    'media_dias' => $mediaDias,
                    'dias_desde_ultima' => $diasDesdeUltima,
                    'percentual' => $percentual,
                    'status' => ($percentual >= 100) ? 'urgente' : 'atencao'
                ];
            }
        }
    }

    usort($sugeridos, function ($a, $b) {
        return $b['percentual'] <=> $a['percentual'];
    });

    echo json_encode(['sucesso' => true, 'sugestoes' => $sugeridos], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    echo json_encode(['sucesso' => false, 'mensagem' => $e->getMessage()]);
}