<?php
header("Content-Type: application/json; charset=UTF-8");

try {
    $pdo = new PDO('sqlite:' . __DIR__ . '/compras.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Garante que a tabela exista
    $pdo->exec("CREATE TABLE IF NOT EXISTS galeria_produtos (
        produto_id INTEGER PRIMARY KEY,
        imagem_url TEXT
    );");

    // Seleciona todas as imagens cadastradas
    $sql = $pdo->query("SELECT * FROM galeria_produtos");
    $linhas = $sql->fetchAll(PDO::FETCH_ASSOC);

    // Monta um mapeamento [id_do_produto => imagem_base64]
    $imagens = [];
    foreach ($linhas as $linha) {
        $imagens[$linha['produto_id']] = $linha['imagem_url'];
    }

    echo json_encode(["sucesso" => true, "imagens" => $imagens]);

} catch (PDOException $e) {
    echo json_encode(["sucesso" => false, "mensagem" => "Erro: " . $e->getMessage()]);
}
?>