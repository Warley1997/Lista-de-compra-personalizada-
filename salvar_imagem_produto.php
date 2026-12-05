<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

try {
    $pdo = new PDO('sqlite:' . __DIR__ . '/compras.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $dados = json_decode(file_get_contents("php://input"), true);

    if (isset($dados['produto_id']) && isset($dados['imagem_url'])) {
        $stmt = $pdo->prepare("UPDATE produtos_catalogo SET imagem_url = :imagem_url WHERE id = :produto_id");
        $stmt->execute([
            ':produto_id' => $dados['produto_id'],
            ':imagem_url' => $dados['imagem_url']
        ]);

        echo json_encode(["sucesso" => true, "mensagem" => "Imagem salva com sucesso!"]);
    } else {
        echo json_encode(["sucesso" => false, "mensagem" => "Dados incompletos."]);
    }

} catch (PDOException $e) {
    echo json_encode(["sucesso" => false, "mensagem" => "Erro: " . $e->getMessage()]);
}
?>