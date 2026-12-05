<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

try {
    $pdo = new PDO('sqlite:' . __DIR__ . '/compras.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $dados = json_decode(file_get_contents("php://input"), true);

    if (isset($dados['produto_id'])) {
        $stmt = $pdo->prepare("DELETE FROM produtos_catalogo WHERE id = :produto_id");
        $stmt->execute([':produto_id' => (int)$dados['produto_id']]);

        echo json_encode(["sucesso" => true, "mensagem" => "Produto excluído com sucesso!"]);
    } else {
        echo json_encode(["sucesso" => false, "mensagem" => "ID do produto inválido."]);
    }

} catch (PDOException $e) {
    echo json_encode(["sucesso" => false, "mensagem" => "Erro: " . $e->getMessage()]);
}
?>