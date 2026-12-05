// 1. Definição das Categorias com suas respectivas cores de identificação
const categorias = {
    1: { nome: "🍞 MERCEARIA / BÁSICOS", cor: "#8B4513" },
    2: { nome: "🥩 AÇOUGUE / PROTEÍNAS", cor: "#D32F2F" },
    3: { nome: "🥦 HORTIFRÚTI", cor: "#388E3C" },
    4: { nome: "🧼 LIMPEZA / HIGIENE", cor: "#1976D2" }
};

// 2. Catálogo de Produtos, Carrinho e Controle de Cupom
let catalogoProdutos = [];
let listaSelecionada = [];
let modoEdicaoAtivo = false;
let listaPendenteDestaqueId = null;

const containerGeral = document.getElementById("container-geral");
const containerCarrinho = document.getElementById("lista-carrinho-visual");
const btnFinalizar = document.getElementById("btn-finalizar");
const btnModoEdicao = document.getElementById("btn-modo-edicao");
const modalCarrinho = document.getElementById("modal-carrinho");
const btnFlutuante = document.getElementById("btn-carrinho-flutuante");
const btnFecharCarrinho = document.getElementById("btn-fechar-carrinho");
const contadorItens = document.getElementById("contador-itens");

async function fetchJsonSeguro(url, opcoes = {}) {
    const resp = await fetch(url, opcoes);
    const texto = await resp.text();
    try {
        return JSON.parse(texto);
    } catch (e) {
        console.warn(`Resposta não-JSON de ${url}:`, texto);
        return { sucesso: false, mensagem: "Resposta inválida do servidor" };
    }
}

// --- SINCRONIZAR RASCUNHO DO CARRINHO NO SQLITE ---
function salvarCarrinhoNoBanco() {
    fetchJsonSeguro("carrinho_api.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ itens: listaSelecionada })
    })
        .then((dados) => {
            if (!dados.sucesso) {
                console.error("Erro ao sincronizar carrinho:", dados.mensagem);
            }
        })
        .catch((err) => console.error("Erro de rede ao salvar carrinho:", err));
}

// --- CARREGAR CATÁLOGO E CARRINHO SALVO DO BANCO (Sem Cache) ---
function carregarCatalogoDoBanco() {
    Promise.all([
        fetchJsonSeguro("obter_catalogo.php", { cache: "no-store" }),
        fetchJsonSeguro("carrinho_api.php", { cache: "no-store" })
    ])
        .then(([dadosCatalogo, dadosCarrinho]) => {
            if (dadosCatalogo.sucesso && Array.isArray(dadosCatalogo.produtos)) {
                catalogoProdutos = dadosCatalogo.produtos;

                const idsValidos = new Set(catalogoProdutos.map((p) => Number(p.id)));
                const itensSalvos =
                    dadosCarrinho.sucesso && Array.isArray(dadosCarrinho.itens)
                        ? dadosCarrinho.itens.map(Number).filter((id) => idsValidos.has(id))
                        : [];

                listaSelecionada = itensSalvos;

                if (
                    dadosCarrinho.sucesso &&
                    Array.isArray(dadosCarrinho.itens) &&
                    itensSalvos.length !== dadosCarrinho.itens.length
                ) {
                    salvarCarrinhoNoBanco();
                }

                aplicarSugestoesPendentes();
            }

            renderizarCatalogo();
            renderizarCarrinhoLateral();
            carregarSugestoesNoTopo();
            verificarAlertasCupom();
        })
        .catch((err) => {
            console.error("Erro ao carregar dados do banco:", err);
            renderizarCatalogo();
            renderizarCarrinhoLateral();
        });
}

// --- IMPORTAR ITENS SUGERIDOS DA PREVISÃO DE REPOSIÇÃO ---
function aplicarSugestoesPendentes() {
    let itensSugeridos = [];
    try {
        itensSugeridos = JSON.parse(localStorage.getItem("itens_sugeridos") || "[]");
    } catch (e) {
        itensSugeridos = [];
    }

    let alterou = false;

    if (Array.isArray(itensSugeridos) && itensSugeridos.length > 0 && catalogoProdutos.length > 0) {
        itensSugeridos.forEach((nomeSugerido) => {
            const produtoEncontrado = catalogoProdutos.find(
                (p) => p.nome.trim().toLowerCase() === String(nomeSugerido).trim().toLowerCase()
            );

            if (produtoEncontrado && !listaSelecionada.includes(produtoEncontrado.id)) {
                listaSelecionada.push(produtoEncontrado.id);
                alterou = true;
            }
        });

        if (alterou) {
            salvarCarrinhoNoBanco();
        }

        localStorage.removeItem("itens_sugeridos");
    }
}

// --- SALVAR IMAGEM ALTERADA NO BANCO ---
function salvarImagemNoBanco(produtoId, imagemBase64) {
    fetchJsonSeguro("salvar_imagem_produto.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ produto_id: produtoId, imagem_url: imagemBase64 })
    })
        .then((dados) => {
            if (!dados.sucesso) {
                console.error("Erro ao salvar imagem:", dados.mensagem);
            }
        })
        .catch((err) => console.error("Erro ao conectar no servidor:", err));
}

// --- ADICIONAR NOVO PRODUTO NO BANCO ---
function adicionarProdutoNoBanco(nome, categoriaId, emoji) {
    fetchJsonSeguro("adicionar_produto.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ nome: nome, categoria_id: categoriaId, emoji: emoji })
    })
        .then((dados) => {
            if (dados.sucesso) {
                carregarCatalogoDoBanco();
            } else {
                alert("Erro ao adicionar produto: " + (dados.mensagem || ""));
            }
        })
        .catch((err) => console.error("Erro ao adicionar:", err));
}

// --- EXCLUIR PRODUTO DO BANCO ---
function excluirProdutoDoBanco(produtoId) {
    if (!confirm("Tem certeza que deseja excluir permanentemente este produto do catálogo?")) {
        return;
    }

    fetchJsonSeguro("excluir_produto.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ produto_id: produtoId })
    })
        .then((dados) => {
            if (dados.sucesso) {
                listaSelecionada = listaSelecionada.filter((id) => id !== produtoId);
                salvarCarrinhoNoBanco();
                carregarCatalogoDoBanco();
            } else {
                alert("Erro ao excluir: " + (dados.mensagem || ""));
            }
        })
        .catch((err) => console.error("Erro ao excluir:", err));
}

function renderizarCatalogo() {
    if (!containerGeral) return;
    containerGeral.innerHTML = "";

    for (const catId in categorias) {
        const secao = document.createElement("section");
        secao.classList.add("secao-categoria");

        const headerCategoria = document.createElement("div");
        headerCategoria.classList.add("header-categoria");

        const titulo = document.createElement("h2");
        titulo.style.color = categorias[catId].cor;
        titulo.style.borderLeftColor = categorias[catId].cor;
        titulo.innerText = categorias[catId].nome;
        headerCategoria.appendChild(titulo);

        if (modoEdicaoAtivo) {
            const btnAdd = document.createElement("button");
            btnAdd.type = "button";
            btnAdd.classList.add("btn-add-produto-topo");
            btnAdd.innerText = "➕ Novo";
            btnAdd.addEventListener("click", () => {
                const nomeNovo = prompt("Nome do novo produto:");
                if (!nomeNovo) return;
                const emojiNovo = prompt("Escolha um emoji para o produto (opcional):", "🛒");
                adicionarProdutoNoBanco(nomeNovo, catId, emojiNovo || "🛒");
            });
            headerCategoria.appendChild(btnAdd);
        }

        secao.appendChild(headerCategoria);

        const gridProdutos = document.createElement("div");
        gridProdutos.classList.add("grid-produtos");

        const produtosDaCategoria = catalogoProdutos.filter((p) => p.categoriaId == catId);

        produtosDaCategoria.forEach((produto) => {
            const card = document.createElement("div");
            card.classList.add("card-produto");

            if (listaSelecionada.includes(produto.id)) {
                card.classList.add("selecionado");
            }

            const elementoVisual = produto.imagemUrl
                ? `<img src="${produto.imagemUrl}" class="foto-produto-carregada" alt="${produto.nome}">`
                : `<div class="emoji-produto">${produto.emoji || "🛒"}</div>`;

            let botoesEdicaoHTML = "";
            if (modoEdicaoAtivo) {
                botoesEdicaoHTML = `
                    <div class="botoes-edicao-card">
                        <label class="btn-upload-foto animate-pop" title="Alterar imagem">
                            📷
                            <input type="file" accept="image/*" class="input-foto" data-id="${produto.id}">
                        </label>
                        <button type="button" class="btn-excluir-produto animate-pop" title="Excluir produto">🗑️</button>
                    </div>
                `;
            }

            card.innerHTML = `
                ${elementoVisual}
                <h3>${produto.nome}</h3>
                ${botoesEdicaoHTML}
            `;

            if (modoEdicaoAtivo) {
                const containerBotoes = card.querySelector(".botoes-edicao-card");
                if (containerBotoes) {
                    containerBotoes.addEventListener("click", (e) => e.stopPropagation());
                }

                const inputFoto = card.querySelector(".input-foto");
                if (inputFoto) {
                    inputFoto.addEventListener("change", (e) => {
                        const arquivo = e.target.files && e.target.files[0];
                        if (arquivo) {
                            const leitor = new FileReader();
                            leitor.onload = function (evento) {
                                const imagemBase64 = evento.target.result;
                                produto.imagemUrl = imagemBase64;
                                salvarImagemNoBanco(produto.id, imagemBase64);
                                renderizarCatalogo();
                                renderizarCarrinhoLateral();
                            };
                            leitor.readAsDataURL(arquivo);
                        }
                    });
                }

                const btnExcluir = card.querySelector(".btn-excluir-produto");
                if (btnExcluir) {
                    btnExcluir.addEventListener("click", () => {
                        excluirProdutoDoBanco(produto.id);
                    });
                }
            }

            card.addEventListener("click", () => {
                if (modoEdicaoAtivo) {
                    const inp = card.querySelector(".input-foto");
                    if (inp) inp.click();
                } else {
                    alternarSelecaoProduto(produto.id);
                }
            });

            gridProdutos.appendChild(card);
        });

        secao.appendChild(gridProdutos);
        containerGeral.appendChild(secao);
    }
}

function renderizarCarrinhoLateral() {
    if (!containerCarrinho) return;
    containerCarrinho.innerHTML = "";

    if (contadorItens) {
        contadorItens.innerText = listaSelecionada.length;
    }

    if (listaSelecionada.length === 0) {
        containerCarrinho.innerHTML = `<p class="carrinho-vazio">Vazio</p>`;
        return;
    }

    for (const catId in categorias) {
        const produtosSelecionadosDaCategoria = catalogoProdutos.filter(
            (produto) => listaSelecionada.includes(produto.id) && produto.categoriaId == catId
        );

        if (produtosSelecionadosDaCategoria.length > 0) {
            const blocoCategoria = document.createElement("div");
            blocoCategoria.style.marginBottom = "15px";

            const subTitulo = document.createElement("h3");
            subTitulo.style.fontSize = "12px";
            subTitulo.style.color = categorias[catId].cor;
            subTitulo.style.marginTop = "12px";
            subTitulo.style.marginBottom = "6px";
            subTitulo.style.textTransform = "uppercase";
            subTitulo.style.fontWeight = "bold";
            subTitulo.innerText = categorias[catId].nome;

            blocoCategoria.appendChild(subTitulo);

            produtosSelecionadosDaCategoria.forEach((produto) => {
                const itemElemento = document.createElement("div");
                itemElemento.classList.add("item-carrinho");

                const elementoVisualCarrinho = produto.imagemUrl
                    ? `<img src="${produto.imagemUrl}" class="foto-carrinho-mini" alt="${produto.nome}">`
                    : `<span>${produto.emoji || "🛒"}</span>`;

                itemElemento.innerHTML = `
                    <div class="item-carrinho-info">
                        ${elementoVisualCarrinho}
                        <span>${produto.nome}</span>
                    </div>
                    <span class="btn-remover-item">❌</span>
                `;

                itemElemento.addEventListener("click", () => {
                    alternarSelecaoProduto(produto.id);
                });

                blocoCategoria.appendChild(itemElemento);
            });

            containerCarrinho.appendChild(blocoCategoria);
        }
    }
}

function alternarSelecaoProduto(id) {
    if (listaSelecionada.includes(id)) {
        listaSelecionada = listaSelecionada.filter((itemId) => itemId !== id);
    } else {
        listaSelecionada.push(id);
    }
    salvarCarrinhoNoBanco();
    renderizarCatalogo();
    renderizarCarrinhoLateral();
    carregarSugestoesNoTopo();
}

// --- FUNÇÃO PARA COMPARTILHAR NO WHATSAPP ---
function enviarWhatsApp(itens) {
    let texto = `🛒 *MINHA LISTA DE COMPRAS* 🛒\n\n`;

    for (const catId in categorias) {
        const itensDaCategoria = itens.filter((p) => p.categoriaId == catId);
        if (itensDaCategoria.length > 0) {
            texto += `*${categorias[catId].nome}*\n`;
            itensDaCategoria.forEach((item) => {
                texto += `_ [ ] ${item.emoji || "🛒"} ${item.nome}_\n`;
            });
            texto += `\n`;
        }
    }

    texto += `*Gerado pela minha Despensa Virtual* 🚀`;

    const linkWhatsApp = `https://api.whatsapp.com/send?text=${encodeURIComponent(texto)}`;
    window.open(linkWhatsApp, "_blank");
}

// --- SALVA NO SQLITE, LIMPA O RASCUNHO, ATIVA ALERTA DE CUPOM E ABRE O WHATSAPP ---
function finalizarLista() {
    if (listaSelecionada.length === 0) {
        alert("Selecione pelo menos um item antes de finalizar!");
        return;
    }

    const itensParaSalvar = listaSelecionada
        .map((id) => catalogoProdutos.find((p) => p.id === id))
        .filter(Boolean);

    fetchJsonSeguro("salvar_lista.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify({ itens: itensParaSalvar })
    })
        .then((dados) => {
            if (dados.sucesso) {
                if (dados.lista_id) {
                    sessionStorage.removeItem(`alerta_cupom_oculto_${dados.lista_id}`);
                }
                verificarAlertasCupom();

                alert("Sucesso! 🎉 Lista gravada no banco de dados. Lembre-se de registrar o JSON do cupom fiscal após a compra!");
                enviarWhatsApp(itensParaSalvar);

                listaSelecionada = [];
                salvarCarrinhoNoBanco();
                renderizarCatalogo();
                renderizarCarrinhoLateral();
                carregarSugestoesNoTopo();
                if (modalCarrinho) modalCarrinho.classList.remove("aberto");
            } else {
                alert("Erro ao salvar no banco: " + (dados.mensagem || ""));
            }
        })
        .catch((erro) => {
            console.error("Erro:", erro);
            alert("Não foi possível conectar ao servidor PHP.");
        });
}

if (btnModoEdicao) {
    btnModoEdicao.addEventListener("click", () => {
        modoEdicaoAtivo = !modoEdicaoAtivo;

        if (modoEdicaoAtivo) {
            btnModoEdicao.classList.add("ativo");
            btnModoEdicao.innerHTML = "✅ Concluir Edição";
            if (containerGeral) containerGeral.classList.add("modo-edicao-tela");
        } else {
            btnModoEdicao.classList.remove("ativo");
            btnModoEdicao.innerHTML = "⚙️ Editar Itens";
            if (containerGeral) containerGeral.classList.remove("modo-edicao-tela");
        }
        renderizarCatalogo();
    });
}

if (btnFlutuante && modalCarrinho) {
    btnFlutuante.addEventListener("click", () => {
        modalCarrinho.classList.add("aberto");
    });
}

if (btnFecharCarrinho && modalCarrinho) {
    btnFecharCarrinho.addEventListener("click", () => {
        modalCarrinho.classList.remove("aberto");
    });
}

if (btnFinalizar) {
    btnFinalizar.addEventListener("click", finalizarLista);
}

// --- CARREGAR BARRA NO TOPO COM BOTÕES ADICIONAR E EM ESTOQUE ---
function carregarSugestoesNoTopo() {
    fetchJsonSeguro("sugestoes_api.php", { cache: "no-store" })
        .then((dados) => {
            const containerSecao = document.getElementById("secao-sugestoes-topo");
            const gridSugestoes = document.getElementById("grid-sugestoes-topo");

            if (!containerSecao || !gridSugestoes) return;

            if (dados.sucesso && Array.isArray(dados.sugestoes) && dados.sugestoes.length > 0) {
                const itensPendentes = dados.sugestoes.filter((item) => {
                    const prodCatalogo = catalogoProdutos.find(
                        (p) => p.nome.trim().toLowerCase() === String(item.nome).trim().toLowerCase()
                    );
                    return !prodCatalogo || !listaSelecionada.includes(prodCatalogo.id);
                });

                if (itensPendentes.length === 0) {
                    containerSecao.style.display = "none";
                    return;
                }

                gridSugestoes.innerHTML = "";

                itensPendentes.forEach((item) => {
                    const prodCatalogo = catalogoProdutos.find(
                        (p) => p.nome.trim().toLowerCase() === String(item.nome).trim().toLowerCase()
                    );

                    const card = document.createElement("div");
                    card.style.cssText = `
                        background: #0f172a;
                        border: 1px solid ${item.status === "urgente" ? "#ef4444" : "#f59e0b"};
                        padding: 8px 12px;
                        border-radius: 8px;
                        display: inline-flex;
                        align-items: center;
                        gap: 10px;
                        font-size: 13px;
                    `;

                    card.innerHTML = `
                        <span style="font-size: 20px;">${item.emoji || "🛒"}</span>
                        <div style="line-height: 1.2; text-align: left;">
                            <div style="font-size: 13px; font-weight: bold; color: #fff;">${item.nome}</div>
                            <div style="font-size: 10px; color: #94a3b8;">Ciclo: ~${item.media_dias}d (há ${item.dias_desde_ultima}d)</div>
                        </div>
                        <div style="display: flex; gap: 6px; margin-left: 6px;">
                            <button type="button" class="btn-acao-add" style="
                                background: #0284c7;
                                color: white;
                                border: none;
                                padding: 5px 9px;
                                border-radius: 5px;
                                cursor: pointer;
                                font-size: 11px;
                                font-weight: bold;
                            ">➕ Adicionar</button>
                            <button type="button" class="btn-acao-estoque" style="
                                background: #334155;
                                color: #38bdf8;
                                border: 1px solid #475569;
                                padding: 5px 8px;
                                border-radius: 5px;
                                cursor: pointer;
                                font-size: 11px;
                                font-weight: bold;
                            ">📦 Em Estoque</button>
                        </div>
                    `;

                    const btnAdd = card.querySelector(".btn-acao-add");
                    if (btnAdd) {
                        btnAdd.addEventListener("click", (e) => {
                            e.stopPropagation();
                            if (prodCatalogo) {
                                alternarSelecaoProduto(prodCatalogo.id);
                            }
                        });
                    }

                    const btnEstoque = card.querySelector(".btn-acao-estoque");
                    if (btnEstoque) {
                        btnEstoque.addEventListener("click", (e) => {
                            e.stopPropagation();
                            marcarComoEmEstoqueTopo(item.nome, card);
                        });
                    }

                    gridSugestoes.appendChild(card);
                });

                containerSecao.style.display = "block";
            } else {
                containerSecao.style.display = "none";
            }
        })
        .catch((err) => console.error("Erro ao carregar sugestões:", err));
}

function marcarComoEmEstoqueTopo(nomeProduto, cardElemento) {
    if (cardElemento) {
        cardElemento.remove();
        const grid = document.getElementById("grid-sugestoes-topo");
        const containerSecao = document.getElementById("secao-sugestoes-topo");

        if (grid && grid.children.length === 0 && containerSecao) {
            containerSecao.style.display = "none";
        }
    }

    fetchJsonSeguro("sugestoes_api.php?acao=em_estoque", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ nome_produto: nomeProduto })
    })
        .then((dados) => {
            if (!dados.sucesso) {
                alert("Erro ao registar estoque: " + (dados.mensagem || ""));
                carregarSugestoesNoTopo();
            }
        })
        .catch((err) => {
            console.error("Erro ao registrar estoque:", err);
            carregarSugestoesNoTopo();
        });
}

// --- ALERTA E IMPORTAÇÃO DE CUPOM FISCAL NA LISTA GERADA ---
function renderizarAlertaCupom(pendentes, listas) {
    const box = document.getElementById("alerta-cupom-pendente");
    const titulo = document.getElementById("alerta-cupom-titulo");
    const desc = document.getElementById("alerta-cupom-desc");
    const select = document.getElementById("select-lista-cupom");
    if (!box) return;

    if (select && Array.isArray(listas)) {
        select.innerHTML = listas
            .map((l) => {
                const st = Number(l.cupom_registrado) === 1 ? "Cupom OK" : "Pendente cupom";
                return `<option value="${l.id}">Lista № ${l.id} (${st} • ${l.total_itens} itens)</option>`;
            })
            .join("");
    }

    const alvo = Array.isArray(pendentes) && pendentes.length > 0 ? pendentes[0] : null;
    if (!alvo || sessionStorage.getItem(`alerta_cupom_oculto_${alvo.id}`) === "1") {
        box.classList.remove("visivel");
        return;
    }

    listaPendenteDestaqueId = alvo.id;
    if (select) select.value = String(alvo.id);
    if (titulo) titulo.textContent = `🧾 Cupom fiscal pendente na Lista № ${alvo.id}`;
    if (desc) {
        desc.textContent = `Lista criada com ${alvo.total_itens} item(ns). Importe o JSON do cupom para registrar quantidades e valores.`;
    }
    box.classList.add("visivel");
}

function verificarAlertasCupom() {
    fetchJsonSeguro("cupom_api.php?acao=pendentes", { cache: "no-store" })
        .then((d) => {
            if (d.sucesso) {
                renderizarAlertaCupom(d.pendentes || [], d.listas || []);
            }
        })
        .catch((err) => console.error("Erro ao verificar pendência de cupom:", err));
}

function abrirModalCupom(listaId = null) {
    const modal = document.getElementById("modal-importar-cupom");
    const select = document.getElementById("select-lista-cupom");
    const status = document.getElementById("status-modal-cupom");
    if (status) status.textContent = "";
    if (select && (listaId || listaPendenteDestaqueId)) {
        select.value = String(listaId || listaPendenteDestaqueId);
    }
    if (modal) {
        modal.classList.add("aberto");
        modal.setAttribute("aria-hidden", "false");
    }
}

function fecharModalCupom() {
    const modal = document.getElementById("modal-importar-cupom");
    if (modal) {
        modal.classList.remove("aberto");
        modal.setAttribute("aria-hidden", "true");
    }
}

document.getElementById("btn-abrir-modal-cupom-header")?.addEventListener("click", () => abrirModalCupom());
document.getElementById("btn-alerta-registrar-cupom")?.addEventListener("click", () => abrirModalCupom(listaPendenteDestaqueId));
document.getElementById("btn-fechar-modal-cupom")?.addEventListener("click", fecharModalCupom);

document.getElementById("btn-alerta-depois")?.addEventListener("click", () => {
    if (listaPendenteDestaqueId) {
        sessionStorage.setItem(`alerta_cupom_oculto_${listaPendenteDestaqueId}`, "1");
    }
    document.getElementById("alerta-cupom-pendente")?.classList.remove("visivel");
});

document.getElementById("input-arquivo-cupom")?.addEventListener("change", async (e) => {
    const arq = e.target.files && e.target.files[0];
    if (!arq) return;
    const txt = document.getElementById("textarea-json-cupom");
    if (txt) txt.value = await arq.text();
});

document.getElementById("btn-enviar-json-cupom")?.addEventListener("click", async () => {
    const listaId = Number(document.getElementById("select-lista-cupom")?.value || 0);
    const raw = (document.getElementById("textarea-json-cupom")?.value || "").trim();
    const status = document.getElementById("status-modal-cupom");

    let parsed;
    try {
        parsed = JSON.parse(raw);
    } catch (e) {
        if (status) status.innerHTML = `<span style="color:#f87171;">JSON inválido: ${e.message}</span>`;
        return;
    }

    const dados = await fetchJsonSeguro("cupom_api.php?acao=conciliar", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ lista_id: listaId, cupom: parsed })
    });

    if (!dados.sucesso) {
        if (status) status.innerHTML = `<span style="color:#f87171;">${dados.mensagem || "Erro ao conciliar."}</span>`;
        return;
    }

    const r = dados.resumo || {};
    if (status) {
        status.innerHTML = `<span style="color:#4ade80;">${dados.mensagem} Casados: ${r.casados} | Extras: ${r.extras} | Não comprados: ${r.nao_comprados}</span>`;
    }
    verificarAlertasCupom();
});

// EXECUÇÃO INICIAL
carregarCatalogoDoBanco();