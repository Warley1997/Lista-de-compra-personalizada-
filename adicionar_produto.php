<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

try {
    $pdo = new PDO('sqlite:' . __DIR__ . '/compras.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $dados = json_decode(file_get_contents("php://input"), true);

    if (!empty($dados['nome']) && isset($dados['categoria_id'])) {
        $stmt = $pdo->prepare("INSERT INTO produtos_catalogo (nome, categoria_id, emoji) VALUES (:nome, :categoria_id, :emoji)");
        $stmt->execute([
            ':nome' => $dados['nome'],
            ':categoria_id' => (int)$dados['categoria_id'],
            ':emoji' => $dados['emoji'] ?? '🛒'
        ]);

        echo json_encode(["sucesso" => true, "mensagem" => "Produto adicionado com sucesso!"]);
    } else {
        echo json_encode(["sucesso" => false, "mensagem" => "Nome ou categoria inválidos."]);
    }

} catch (PDOException $e) {
    echo json_encode(["sucesso" => false, "mensagem" => "Erro: " . $e->getMessage()]);
}
?>