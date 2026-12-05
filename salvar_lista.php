<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

try {
    // Conecta ou cria o arquivo do banco SQLite
    $pdo = new PDO('sqlite:' . __DIR__ . '/compras.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Cria a tabela de listas se não existir
    $pdo->exec("CREATE TABLE IF NOT EXISTS listas (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        data_criacao DATETIME DEFAULT CURRENT_TIMESTAMP
    );");

    // Cria a tabela de itens se não existir
    $pdo->exec("CREATE TABLE IF NOT EXISTS itens_lista (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        lista_id INTEGER,
        produto_id INTEGER,
        nome_produto TEXT,
        emoji TEXT,
        imagem_url TEXT,
        FOREIGN KEY (lista_id) REFERENCES listas(id)
    );");

    // Tabela unificada para o Catálogo Geral
    $pdo->exec("CREATE TABLE IF NOT EXISTS produtos_catalogo (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nome TEXT NOT NULL,
        categoria_id INTEGER NOT NULL,
        emoji TEXT,
        imagem_url TEXT
    );");

    // Tenta adicionar a coluna imagem_url na tabela itens_lista caso o banco já existisse
    try {
        @$pdo->exec("ALTER TABLE itens_lista ADD COLUMN imagem_url TEXT;");
    } catch (Exception $e) {}

    // Pega o conteúdo enviado via POST pelo JavaScript
    $dadosRecebidos = json_decode(file_get_contents("php://input"), true);

    if (!empty($dadosRecebidos) && isset($dadosRecebidos['itens'])) {
        
        $stmtLista = $pdo->prepare("INSERT INTO listas DEFAULT VALUES");
        $stmtLista->execute();
        $listaId = $pdo->lastInsertId(); 

        $stmtItem = $pdo->prepare("INSERT INTO itens_lista (lista_id, produto_id, nome_produto, emoji, imagem_url) VALUES (:lista_id, :produto_id, :nome_produto, :emoji, :imagem_url)");

        foreach ($dadosRecebidos['itens'] as $item) {
            $stmtItem->execute([
                ':lista_id' => $listaId,
                ':produto_id' => $item['id'],
                ':nome_produto' => $item['nome'],
                ':emoji' => $item['emoji'] ?? '',
                ':imagem_url' => $item['imagemUrl'] ?? null
            ]);
        }

        echo json_encode(["sucesso" => true, "mensagem" => "Lista nº $listaId salva no SQLite!"]);
    } else {
        echo json_encode(["sucesso" => false, "mensagem" => "Nenhum item selecionado."]);
    }

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["sucesso" => false, "mensagem" => "Erro no banco: " . $e->getMessage()]);
}
?>