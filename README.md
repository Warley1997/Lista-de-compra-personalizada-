# 🛒 Lista de Compras & Despensa Inteligente

Aplicação web auto-hospedada (*local-first*) desenvolvida em **PHP** e **SQLite** para gerenciar o estoque da despensa doméstica, acompanhar variações de preços e gerar listas de compras automaticamente antes que os itens acabem.

## ✨ Funcionalidades

- **Controle de Despensa:** Cadastro de itens com quantidade atual, unidade de medida, categoria e estoque mínimo ideal.
- **Lista de Compras Automática:** Identifica produtos abaixo do nível mínimo definido e monta a lista de reposição com um clique.
- **Modo Mercado (Checklist):** Interface responsiva otimizada para uso no celular durante as compras, permitindo marcar itens no carrinho e registrar o valor pago.
- **Histórico de Preços e Gastos:** Registro automático do histórico de compras para comparar preços entre idas ao mercado e calcular o total gasto.
- **Arquitetura Local e Leve:** Funciona integralmente em rede local ou VPN privada sem depender de nuvem comercial ou assinaturas, usando banco de dados em arquivo único (`SQLite`).

## 🛠️ Tecnologias Utilizadas

- **Backend:** PHP 8+
- **Banco de Dados:** SQLite 3 (PDO)
- **Frontend:** HTML5, CSS3 / Tailwind CSS e JavaScript (Fetch API)
- **Servidor:** Apache, Nginx ou Docker (CasaOS)

## 🚀 Como Usar

1. Coloque os arquivos do projeto na pasta raiz do seu servidor web (ex: `/var/www/html/lista-compras`).
2. Garanta que a extensão `pdo_sqlite` esteja ativa no PHP e que a pasta tenha permissão de escrita para criação do banco de dados.
3. Acesse pelo navegador em `http://SEU-IP-LOCAL/lista-compras`.
