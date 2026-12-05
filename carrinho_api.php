<?php
header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

try {
    $pdo = new PDO('sqlite:' . __DIR__ . '/compras.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Garante que a tabela de rascunho exista no compras.db
    $pdo->exec("CREATE TABLE IF NOT EXISTS carrinho_rascunho (
        produto_id INTEGER PRIMARY KEY
    );");

    $metodo = $_SERVER['REQUEST_METHOD'];

    if ($metodo === 'GET') {
        $stmt = $pdo->query("SELECT produto_id FROM carrinho_rascunho ORDER BY rowid ASC");
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $ids = array_map('intval', $ids);

        echo json_encode([
            "sucesso" => true,
            "itens" => $ids
        ]);
        exit;
    }

    if ($metodo === 'POST') {
        $dados = json_decode(file_get_contents("php://input"), true);
        $itens = isset($dados['itens']) && is_array($dados['itens']) ? $dados['itens'] : [];

        $pdo->beginTransaction();
        $pdo->exec("DELETE FROM carrinho_rascunho");

        if (count($itens) > 0) {
            $stmt = $pdo->prepare("INSERT OR IGNORE INTO carrinho_rascunho (produto_id) VALUES (:id)");
            foreach ($itens as $id) {
                $idInt = (int)$id;
                if ($idInt > 0) {
                    $stmt->execute([':id' => $idInt]);
                }
            }
        }

        $pdo->commit();

        echo json_encode([
            "sucesso" => true,
            "mensagem" => "Carrinho atualizado com sucesso!"
        ]);
        exit;
    }

    echo json_encode(["sucesso" => false, "mensagem" => "Método não suportado."]);

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(["sucesso" => false, "mensagem" => "Erro: " . $e->getMessage()]);
}
?>