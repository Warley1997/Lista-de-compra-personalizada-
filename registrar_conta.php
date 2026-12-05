<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["sucesso" => false, "mensagem" => "Método não permitido."]);
    exit;
}

try {
    $pdo = new PDO('sqlite:' . __DIR__ . '/compras.db');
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

    $dados = json_decode(file_get_contents("php://input"), true);
    if (!is_array($dados)) {
        $dados = $_POST;
    }

    $conta = mb_strtoupper(trim((string)($dados['conta'] ?? '')), 'UTF-8');
    $referencia = trim((string)($dados['referencia'] ?? date('Y-m')));
    $valorRaw = $dados['valor'] ?? 0;

    if (is_string($valorRaw)) {
        // Aceita "145,90" ou "145.90" ou "R$ 145,90"
        $limpo = preg_replace('/[^\d,.-]/', '', $valorRaw);
        if (strpos($limpo, ',') !== false && strpos($limpo, '.') !== false) {
            $limpo = str_replace('.', '', $limpo);
        }
        $valor = (float)str_replace(',', '.', $limpo);
    } else {
        $valor = (float)$valorRaw;
    }

    $dataPagamento = trim((string)($dados['data_pagamento'] ?? date('Y-m-d')));
    $observacao = trim((string)($dados['observacao'] ?? 'Baixado pela Agenda'));

    if ($conta === '' || $valor <= 0) {
        echo json_encode([
            "sucesso" => false,
            "mensagem" => "O valor da conta paga é obrigatório e deve ser maior que zero."
        ]);
        exit;
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataPagamento)) {
        $dataPagamento = date('Y-m-d');
    }

    $stmt = $pdo->prepare("INSERT INTO historico_contas
        (conta, referencia, valor, data_pagamento, observacao)
        VALUES (:conta, :referencia, :valor, :data_pagamento, :observacao)");

    $stmt->execute([
        ':conta' => $conta,
        ':referencia' => $referencia,
        ':valor' => $valor,
        ':data_pagamento' => $dataPagamento,
        ':observacao' => $observacao !== '' ? $observacao : null
    ]);

    echo json_encode([
        "sucesso" => true,
        "id" => (int)$pdo->lastInsertId(),
        "mensagem" => "Pagamento registrado automaticamente na Despensa!"
    ]);

} catch (PDOException $e) {
    echo json_encode([
        "sucesso" => false,
        "mensagem" => "Erro no banco da Despensa: " . $e->getMessage()
    ]);
}
?>