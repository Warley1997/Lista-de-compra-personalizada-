<?php
header("Content-Type: application/json; charset=UTF-8");

try {
    $pdo = new PDO('sqlite:' . __DIR__ . '/compras.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1. Garante que a tabela exista
    $pdo->exec("CREATE TABLE IF NOT EXISTS produtos_catalogo (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nome TEXT NOT NULL,
        categoria_id INTEGER NOT NULL,
        emoji TEXT,
        imagem_url TEXT
    );");

    // 2. Se a tabela estiver vazia, popula ela imediatamente com os itens padrão
    $verificar = $pdo->query("SELECT COUNT(*) FROM produtos_catalogo")->fetchColumn();
    if ($verificar == 0) {
        $produtosIniciais = [
            ['nome' => 'Arroz 5kg', 'cat' => 1, 'emoji' => '🌾'],
            ['nome' => 'Feijão 1kg', 'cat' => 1, 'emoji' => '🫘'],
            ['nome' => 'Açúcar 1kg', 'cat' => 1, 'emoji' => '🧂'],
            ['nome' => 'Café Moído', 'cat' => 1, 'emoji' => '☕'],
            ['nome' => 'Óleo de Soja', 'cat' => 1, 'emoji' => '🍾'],
            ['nome' => 'Sal Refinado', 'cat' => 1, 'emoji' => '🧂'],
            ['nome' => 'Macarrão', 'cat' => 1, 'emoji' => '🍝'],
            ['nome' => 'Molho Tomate', 'cat' => 1, 'emoji' => '🥫'],
            ['nome' => 'Farinha Trigo', 'cat' => 1, 'emoji' => '🌾'],
            ['nome' => 'Leite Caixa', 'cat' => 1, 'emoji' => '🥛'],
            ['nome' => 'Manteiga', 'cat' => 1, 'emoji' => '🧈'],
            ['nome' => 'Biscoito', 'cat' => 1, 'emoji' => '🍪'],
            ['nome' => 'Ovos', 'cat' => 1, 'emoji' => '🥚'],
            ['nome' => 'Pão de Forma', 'cat' => 1, 'emoji' => '🍞'],

            ['nome' => 'Alcatra kg', 'cat' => 2, 'emoji' => '🥩'],
            ['nome' => 'Patinho Moído', 'cat' => 2, 'emoji' => '🥩'],
            ['nome' => 'Contra Filé', 'cat' => 2, 'emoji' => '🥩'],
            ['nome' => 'Copa Lombo', 'cat' => 2, 'emoji' => '🥩'],
            ['nome' => 'Peito Frango', 'cat' => 2, 'emoji' => '🍗'],
            ['nome' => 'Coxa Frango', 'cat' => 2, 'emoji' => '🍗'],
            ['nome' => 'Coração Frango', 'cat' => 2, 'emoji' => '🍗'],
            ['nome' => 'Linguiça', 'cat' => 2, 'emoji' => '🌭'],
            ['nome' => 'Presunto', 'cat' => 2, 'emoji' => '🥓'],
            ['nome' => 'Muçarela', 'cat' => 2, 'emoji' => '🧀'],

            ['nome' => 'Tomate', 'cat' => 3, 'emoji' => '🍅'],
            ['nome' => 'Cebola', 'cat' => 3, 'emoji' => '🧅'],
            ['nome' => 'Alho', 'cat' => 3, 'emoji' => '🧄'],
            ['nome' => 'Batata', 'cat' => 3, 'emoji' => '🥔'],
            ['nome' => 'Cenoura', 'cat' => 3, 'emoji' => '🥕'],
            ['nome' => 'Banana', 'cat' => 3, 'emoji' => '🍌'],
            ['nome' => 'Maçã', 'cat' => 3, 'emoji' => '🍎'],
            ['nome' => 'Laranja', 'cat' => 3, 'emoji' => '🍊'],
            ['nome' => 'Limão', 'cat' => 3, 'emoji' => '🍋'],
            ['nome' => 'Alface', 'cat' => 3, 'emoji' => '🥬'],
            ['nome' => 'Couve Maço', 'cat' => 3, 'emoji' => '🥬'],
            ['nome' => 'Pimentão', 'cat' => 3, 'emoji' => '🫑'],

            ['nome' => 'Detergente', 'cat' => 4, 'emoji' => '🧼'],
            ['nome' => 'Sabão em Pó', 'cat' => 4, 'emoji' => '📦'],
            ['nome' => 'Amaciante', 'cat' => 4, 'emoji' => '🧴'],
            ['nome' => 'Água Sanitária', 'cat' => 4, 'emoji' => '🧪'],
            ['nome' => 'Desinfetante', 'cat' => 4, 'emoji' => '🧴'],
            ['nome' => 'Esponja', 'cat' => 4, 'emoji' => '🧽'],
            ['nome' => 'Sabão Barra', 'cat' => 4, 'emoji' => '🧼'],
            ['nome' => 'Papel Higiênico', 'cat' => 4, 'emoji' => '🧻'],
            ['nome' => 'Sabonete', 'cat' => 4, 'emoji' => '🧼'],
            ['nome' => 'Creme Dental', 'cat' => 4, 'emoji' => '🪥'],
            ['nome' => 'Shampoo', 'cat' => 4, 'emoji' => '🧴']
        ];

        $stmt = $pdo->prepare("INSERT INTO produtos_catalogo (nome, categoria_id, emoji) VALUES (:nome, :cat, :emoji)");
        foreach ($produtosIniciais as $p) {
            $stmt->execute([':nome' => $p['nome'], ':cat' => $p['cat'], ':emoji' => $p['emoji']]);
        }
    }

    // 3. Seleciona todos os produtos cadastrados
    $sql = $pdo->query("SELECT * FROM produtos_catalogo ORDER BY id ASC");
    $linhas = $sql->fetchAll(PDO::FETCH_ASSOC);

    $produtos = [];
    foreach ($linhas as $linha) {
        $produtos[] = [
            'id' => (int)$linha['id'],
            'nome' => $linha['nome'],
            'categoriaId' => (int)$linha['categoria_id'],
            'emoji' => $linha['emoji'],
            'imagemUrl' => $linha['imagem_url']
        ];
    }

    echo json_encode(["sucesso" => true, "produtos" => $produtos]);

} catch (PDOException $e) {
    echo json_encode(["sucesso" => false, "mensagem" => "Erro: " . $e->getMessage()]);
}
?>