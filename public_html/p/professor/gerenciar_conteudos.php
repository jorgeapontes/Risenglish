<?php
require_once '../includes/verifica_sessao.php';
require_once '../includes/conexao.php';
require_once '../includes/auditoria.php';

// Garante que apenas professor acessa esta página
if ($_SESSION['user_tipo'] !== 'professor') {
    header("Location: ../login?erro=acesso_negado");
    exit;
}

$professor_id = $_SESSION['user_id'];
$mensagem = '';
$sucesso = false;
$tipo_mensagem = '';

// --- LÓGICA DE CADASTRO/EDIÇÃO DE GRUPO ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_grupo'])) {
    $nome = trim($_POST['nome_grupo']);
    $descricao = trim($_POST['descricao_grupo']);
    $cor = $_POST['cor_grupo'] ?? '#081d40';
    $icone = $_POST['icone_grupo'] ?? 'fas fa-layer-group';
    $acao = $_POST['acao_grupo'];
    $grupo_id = $_POST['grupo_id'] ?? null;
    
    if ($acao === 'cadastrar') {
        $sql = "INSERT INTO grupos_conteudos (professor_id, nome, descricao, cor, icone, ordem) 
                VALUES (:professor_id, :nome, :descricao, :cor, :icone, 0)";
        $stmt = $pdo->prepare($sql);
        if ($stmt->execute([
            ':professor_id' => $professor_id, 
            ':nome' => $nome, 
            ':descricao' => $descricao,
            ':cor' => $cor,
            ':icone' => $icone
        ])) {
            $mensagem = "Grupo cadastrado com sucesso!";
            $sucesso = true;
            $tipo_mensagem = 'success';
        }
    } elseif ($acao === 'editar' && $grupo_id) {
        $sql = "UPDATE grupos_conteudos SET nome = :nome, descricao = :descricao, cor = :cor, icone = :icone 
                WHERE id = :id AND professor_id = :professor_id";
        $stmt = $pdo->prepare($sql);
        if ($stmt->execute([
            ':nome' => $nome, 
            ':descricao' => $descricao,
            ':cor' => $cor,
            ':icone' => $icone,
            ':id' => $grupo_id, 
            ':professor_id' => $professor_id
        ])) {
            $mensagem = "Grupo atualizado com sucesso!";
            $sucesso = true;
            $tipo_mensagem = 'success';
        }
    }
}

// --- LÓGICA DE EXCLUSÃO DE GRUPO ---
if (isset($_GET['excluir_grupo'])) {
    $id_excluir = $_GET['excluir_grupo'];
    
    $stmt_nome = $pdo->prepare("SELECT nome FROM grupos_conteudos WHERE id = ? AND professor_id = ?");
    $stmt_nome->execute([$id_excluir, $professor_id]);
    $nome_grupo = $stmt_nome->fetchColumn();

    // Primeiro, atualizar os conteúdos para remover o vínculo com o grupo
    $sql_update = "UPDATE conteudos SET grupo_id = NULL WHERE grupo_id = :grupo_id AND professor_id = :professor_id";
    $stmt_update = $pdo->prepare($sql_update);
    $stmt_update->execute([':grupo_id' => $id_excluir, ':professor_id' => $professor_id]);
    
    // Depois, excluir o grupo
    $sql = "DELETE FROM grupos_conteudos WHERE id = :id AND professor_id = :professor_id";
    $stmt = $pdo->prepare($sql);
    if ($stmt->execute([':id' => $id_excluir, ':professor_id' => $professor_id])) {
        if ($nome_grupo !== false) {
            registrar_auditoria('grupo_excluido', "Excluiu o grupo de temas \"{$nome_grupo}\"", 'grupo', $id_excluir);
        }
        $mensagem = "Grupo excluído com sucesso!";
        $sucesso = true;
        $tipo_mensagem = 'success';
    }
}

// --- LÓGICA DE CADASTRO/EDIÇÃO DE TEMA (agora com grupo) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_tema'])) {
    $titulo = trim($_POST['titulo']);
    $descricao = trim($_POST['descricao']);
    $grupo_id = !empty($_POST['grupo_id']) ? $_POST['grupo_id'] : null;
    $acao = $_POST['acao_tema'];
    $conteudo_id = $_POST['conteudo_id'] ?? null;
    
    if ($acao === 'cadastrar') {
        $sql = "INSERT INTO conteudos (professor_id, parent_id, grupo_id, titulo, descricao, tipo_arquivo, caminho_arquivo, data_upload) 
                VALUES (:professor_id, NULL, :grupo_id, :titulo, :descricao, 'TEMA', '', NOW())";
        $stmt = $pdo->prepare($sql);
        if ($stmt->execute([
            ':professor_id' => $professor_id, 
            ':grupo_id' => $grupo_id,
            ':titulo' => $titulo, 
            ':descricao' => $descricao
        ])) {
            $mensagem = "Tema cadastrado com sucesso!";
            $sucesso = true;
            $tipo_mensagem = 'success';
        }
    } elseif ($acao === 'editar' && $conteudo_id) {
        $sql = "UPDATE conteudos SET titulo = :titulo, descricao = :descricao, grupo_id = :grupo_id 
                WHERE id = :id AND professor_id = :professor_id";
        $stmt = $pdo->prepare($sql);
        if ($stmt->execute([
            ':titulo' => $titulo, 
            ':descricao' => $descricao,
            ':grupo_id' => $grupo_id,
            ':id' => $conteudo_id, 
            ':professor_id' => $professor_id
        ])) {
            $mensagem = "Tema atualizado com sucesso!";
            $sucesso = true;
            $tipo_mensagem = 'success';
        }
    }
}

// --- LÓGICA DE EXCLUSÃO DE TEMA ---
if (isset($_GET['excluir_tema'])) {
    $id_excluir = $_GET['excluir_tema'];

    // Um tema com arquivos/subpastas não pode ser excluído: os itens dele ficariam órfãos
    // no banco e os arquivos esquecidos no servidor (mesma regra das subpastas).
    $stmt_itens = $pdo->prepare("SELECT COUNT(*) FROM conteudos WHERE parent_id = :id");
    $stmt_itens->execute([':id' => $id_excluir]);
    $total_itens = (int) $stmt_itens->fetchColumn();

    if ($total_itens > 0) {
        $mensagem = "Não é possível excluir o tema porque ele contém {$total_itens} item(ns). Exclua os arquivos e subpastas do tema primeiro.";
        $sucesso = false;
        $tipo_mensagem = 'danger';
    } else {
        $stmt_nome = $pdo->prepare("SELECT titulo FROM conteudos WHERE id = ? AND professor_id = ?");
        $stmt_nome->execute([$id_excluir, $professor_id]);
        $titulo_tema = $stmt_nome->fetchColumn();

        $sql = "DELETE FROM conteudos WHERE id = :id AND professor_id = :professor_id";
        $stmt = $pdo->prepare($sql);
        if ($stmt->execute([':id' => $id_excluir, ':professor_id' => $professor_id])) {
            if ($titulo_tema !== false) {
                registrar_auditoria('tema_excluido', "Excluiu o tema \"{$titulo_tema}\"", 'tema', $id_excluir);
            }
            $mensagem = "Tema excluído com sucesso!";
            $sucesso = true;
            $tipo_mensagem = 'success';
        }
    }
}

// --- LÓGICA PARA MOVER TEMA PARA OUTRO GRUPO ---
if (isset($_POST['mover_tema'])) {
    $tema_id = $_POST['tema_id'];
    $grupo_destino = !empty($_POST['grupo_destino']) ? $_POST['grupo_destino'] : null;
    
    $sql = "UPDATE conteudos SET grupo_id = :grupo_id WHERE id = :id AND professor_id = :professor_id";
    $stmt = $pdo->prepare($sql);
    if ($stmt->execute([
        ':grupo_id' => $grupo_destino,
        ':id' => $tema_id,
        ':professor_id' => $professor_id
    ])) {
        $mensagem = "Tema movido com sucesso!";
        $sucesso = true;
        $tipo_mensagem = 'success';
    }
}

// --- CONSULTA DOS GRUPOS (COMPARTILHADO) ---
$sql_grupos = "SELECT g.*, u.nome AS autor_grupo FROM grupos_conteudos g JOIN usuarios u ON g.professor_id = u.id ORDER BY g.ordem ASC, g.nome ASC";
$stmt_grupos = $pdo->prepare($sql_grupos);
$stmt_grupos->execute();
$grupos = $stmt_grupos->fetchAll(PDO::FETCH_ASSOC);

// --- CONSULTA DOS TEMAS NÃO AGRUPADOS (sem grupo) ---
$sql_temas_sem_grupo = "SELECT c.*, u.nome as nome_professor FROM conteudos c 
                         JOIN usuarios u ON c.professor_id = u.id 
                         WHERE c.parent_id IS NULL AND c.tipo_arquivo = 'TEMA' 
                         AND c.grupo_id IS NULL 
                         ORDER BY c.titulo ASC";
$stmt_temas_sem_grupo = $pdo->prepare($sql_temas_sem_grupo);
$stmt_temas_sem_grupo->execute();
$temas_sem_grupo = $stmt_temas_sem_grupo->fetchAll(PDO::FETCH_ASSOC);

// --- CONSULTA DOS TEMAS POR GRUPO ---
$temas_por_grupo = [];
foreach ($grupos as $grupo) {
    $sql_temas = "SELECT c.*, u.nome as nome_professor FROM conteudos c 
                  JOIN usuarios u ON c.professor_id = u.id 
                  WHERE c.parent_id IS NULL AND c.tipo_arquivo = 'TEMA' 
                  AND c.grupo_id = :grupo_id
                  ORDER BY c.titulo ASC";
    $stmt_temas = $pdo->prepare($sql_temas);
    $stmt_temas->execute([
        ':grupo_id' => $grupo['id']
    ]);
    $temas_por_grupo[$grupo['id']] = $stmt_temas->fetchAll(PDO::FETCH_ASSOC);
}

// --- CONSULTA DE TODOS OS TEMAS (para usar nos selects) ---
$sql_todos_temas = "SELECT * FROM conteudos WHERE parent_id IS NULL AND tipo_arquivo = 'TEMA' ORDER BY titulo ASC";
$stmt_todos_temas = $pdo->prepare($sql_todos_temas);
$stmt_todos_temas->execute();
$todos_temas = $stmt_todos_temas->fetchAll(PDO::FETCH_ASSOC);

// ===== BUSCAR NOTIFICAÇÕES NÃO LIDAS =====
$sql_notificacoes = "SELECT COUNT(*) as total FROM notificacoes WHERE usuario_id = :professor_id AND lida = 0";
$stmt_notif = $pdo->prepare($sql_notificacoes);
$stmt_notif->execute([':professor_id' => $professor_id]);
$total_notificacoes_nao_lidas = $stmt_notif->fetch(PDO::FETCH_ASSOC)['total'];

// Array de ícones disponíveis
$icones_disponiveis = [
    'fas fa-layer-group' => 'Camadas',
    'fas fa-book-open' => 'Livro aberto',
    'fas fa-graduation-cap' => 'Graduação',
    'fas fa-language' => 'Idioma',
    'fas fa-globe' => 'Globo',
    'fas fa-users' => 'Usuários',
    'fas fa-chart-line' => 'Gráfico',
    'fas fa-business-time' => 'Negócios',
    'fas fa-comments' => 'Conversação',
    'fas fa-microphone' => 'Microfone',
    'fas fa-music' => 'Música',
    'fas fa-film' => 'Filme',
    'fas fa-newspaper' => 'Notícias',
    'fas fa-pencil-alt' => 'Escrita',
    'fas fa-spell-check' => 'Gramática',
    'fas fa-volume-up' => 'Pronúncia'
];
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciar Conteúdos - Professor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha384-nRgPTkuX86pH8yjPJUAFuASXQSSl2/bBUiNV47vSYpKFxHJhbcrGnmlYpYJMeD7a" crossorigin="anonymous">
    <link rel="shortcut icon" href="../../LogoRisenglish.png" type="image/x-icon">
    <link rel="stylesheet" href="../../css/professor/base.css?v=<?= @filemtime(__DIR__ . '/../../css/professor/base.css') ?>">
    <link rel="stylesheet" href="../../css/professor/gerenciar_conteudos.css?v=<?= @filemtime(__DIR__ . '/../../css/professor/gerenciar_conteudos.css') ?>">
</head>
<body>
    <div class="container-fluid p-0">
        <div class="row g-0">
            <?php
            $paginaAtiva = 'conteudos';
            require '../includes/layout/professor_sidebar.php';
            ?>

            <div class="col-12 col-md-10 main-content p-4">
                <h2 class="mb-4 mt-3">Biblioteca de Conteúdos</h2>
                
                <?php if ($mensagem): ?>
                    <div class="alert alert-<?= $sucesso ? 'success' : 'danger' ?> alert-dismissible fade show"><?= $mensagem ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
                <?php endif; ?>

                <!-- Botões de Ação -->
                <div class="mb-3 d-flex gap-2">
                    <button class="btn btn-custom-dark shadow-sm" onclick="toggleForm('grupo')">
                        <i class="fas fa-layer-group me-2"></i> Novo Grupo
                    </button>
                    <button class="btn btn-custom-outline-dark shadow-sm" onclick="toggleForm('tema')">
                        <i class="fas fa-folder-plus me-2"></i> Novo Tema
                    </button>
                </div>

                <!-- Formulário Novo Grupo -->
                <div id="formNovoGrupo" class="card rounded biblioteca-container mb-4 shadow-sm">
                    <div class="card-header bg-dark text-white">
                        <i class="fas fa-layer-group me-2"></i> Criar Novo Grupo
                    </div>
                    <div class="card-body">
                        <form action="gerenciar_conteudos" method="POST">
                            <input type="hidden" name="acao_grupo" value="cadastrar">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Nome do Grupo</label>
                                    <input type="text" class="form-control" name="nome_grupo" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Descrição</label>
                                    <input type="text" class="form-control" name="descricao_grupo" placeholder="Opcional">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label fw-bold">Cor</label>
                                    <input type="color" class="form-control form-control-color" name="cor_grupo" value="#081d40">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label fw-bold">Ícone</label>
                                    <select class="form-select" name="icone_grupo">
                                        <?php foreach ($icones_disponiveis as $icone => $desc): ?>
                                            <option value="<?= $icone ?>" <?= $icone == 'fas fa-layer-group' ? 'selected' : '' ?>>
                                                <?= $desc ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-success">Criar Grupo</button>
                                    <button type="button" class="btn btn-secondary" onclick="toggleForm('grupo')">Cancelar</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Formulário Novo Tema -->
                <div id="formNovoTema" class="card rounded biblioteca-container mb-4 shadow-sm">
                    <div class="card-header bg-dark text-white">
                        <i class="fas fa-folder-plus me-2"></i> Criar Novo Tema
                    </div>
                    <div class="card-body">
                        <form action="gerenciar_conteudos" method="POST">
                            <input type="hidden" name="acao_tema" value="cadastrar">
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <label class="form-label fw-bold">Título do Tema</label>
                                    <input type="text" class="form-control" name="titulo" required>
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label fw-bold">Descrição</label>
                                    <input type="text" class="form-control" name="descricao" placeholder="Opcional">
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label fw-bold">Grupo (opcional)</label>
                                    <select class="form-select" name="grupo_id">
                                        <option value="">-- Sem grupo --</option>
                                        <?php foreach ($grupos as $grupo): ?>
                                            <option value="<?= $grupo['id'] ?>"><?= htmlspecialchars($grupo['nome']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2 d-flex align-items-end">
                                    <button type="submit" class="btn btn-success w-100">Criar</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Lista de Grupos e Temas -->
                <div class="biblioteca-container">
                    <?php if (empty($grupos) && empty($temas_sem_grupo)): ?>
                        <div class="alert alert-info text-center">
                            <i class="fas fa-info-circle me-2"></i>
                            Nenhum grupo ou tema cadastrado. Comece criando um grupo ou tema!
                        </div>
                    <?php else: ?>
                        
                        <!-- Grupos -->
                        <?php foreach ($grupos as $grupo): 
                            $temas_do_grupo = $temas_por_grupo[$grupo['id']] ?? [];
                            $total_temas = count($temas_do_grupo);
                        ?>
                            <div class="grupo-item shadow-sm">
                                <div class="grupo-header" onclick="toggleGrupo(<?= $grupo['id'] ?>)">
                                    <div class="grupo-titulo">
                                        <div class="grupo-icone" style="background-color: <?= $grupo['cor'] ?>">
                                            <i class="<?= $grupo['icone'] ?>"></i>
                                        </div>
                                        <div>
                                            <h5 class="mb-0"><?= htmlspecialchars($grupo['nome']) ?></h5>
                                            <?php if ($grupo['descricao']): ?>
                                                <small class="text-muted d-block"><?= htmlspecialchars($grupo['descricao']) ?></small>
                                            <?php endif; ?>
                                            <small class="text-muted">Criado por: <?= htmlspecialchars($grupo['autor_grupo'] ?? 'Desconhecido') ?></small>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center gap-3">
                                        <span class="badge-count"><?= $total_temas ?> temas</span>
                                        <div class="btn-group">
                                            <?php if ($grupo['professor_id'] == $professor_id): ?>
                                                <button class="btn btn-sm btn-link text-primary" onclick="event.stopPropagation(); editarGrupo(<?= $grupo['id'] ?>, <?= js_attr($grupo['nome']) ?>, <?= js_attr($grupo['descricao'] ?? '') ?>, <?= js_attr($grupo['cor'] ?? '') ?>, <?= js_attr($grupo['icone'] ?? '') ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="btn btn-sm btn-link text-danger" onclick="event.stopPropagation(); confirmarExclusaoGrupo(<?= $grupo['id'] ?>, <?= js_attr($grupo['nome']) ?>)">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-link text-secondary" disabled title="Grupo compartilhado; apenas leitura para você">
                                                    <i class="fas fa-lock"></i>
                                                </button>
                                            <?php endif; ?>
                                            <button class="btn btn-sm btn-link text-dark" onclick="event.stopPropagation();">
                                                <i class="fas fa-chevron-right rotate-icon" id="icone-grupo-<?= $grupo['id'] ?>"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div class="grupo-conteudo" id="grupo-<?= $grupo['id'] ?>" style="display: none;">
                                    <?php if (empty($temas_do_grupo)): ?>
                                        <p class="text-center text-muted py-3 mb-0">
                                            <i class="fas fa-folder-open me-2"></i>
                                            Nenhum tema neste grupo. 
                                            <a href="#" onclick="abrirFormTema(<?= $grupo['id'] ?>)">Adicionar tema</a>
                                        </p>
                                    <?php else: ?>
                                        <ul class="list-group list-group-flush">
                                            <?php 
                                            $contador = 1;
                                            foreach ($temas_do_grupo as $tema): 
                                            ?>
                                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                                    <div class="w-100" onclick="window.location.href='gerenciar_arquivos_tema?tema_id=<?= $tema['id'] ?>'">
                                                        <div>
                                                            <span class="text-muted fw-bold me-2"><?= $contador ?>.</span>
                                                            <strong class="text-dark"><i class="fas fa-folder me-2"></i> <?= htmlspecialchars($tema['titulo']) ?></strong>
                                                        </div>
                                                        <small class="text-muted ms-4"><?= htmlspecialchars($tema['descricao'] ?: 'Sem descrição.') ?></small>
                                                    </div>
                                                    <div class="actions d-flex">
                                                        <?php if ($tema['professor_id'] == $professor_id): ?>
                                                            <button class="btn btn-sm btn-link text-primary me-2" onclick="event.stopPropagation(); editarTema(<?= $tema['id'] ?>, <?= js_attr($tema['titulo']) ?>, <?= js_attr($tema['descricao'] ?? '') ?>, <?= $tema['grupo_id'] ?: 'null' ?>)">
                                                                <i class="fas fa-edit"></i>
                                                            </button>
                                                            <button class="btn btn-sm btn-link text-warning me-2" onclick="event.stopPropagation(); abrirModalMover(<?= $tema['id'] ?>, <?= js_attr($tema['titulo']) ?>, <?= $tema['grupo_id'] ?: 'null' ?>)">
                                                                <i class="fas fa-arrows-alt"></i>
                                                            </button>
                                                            <button class="btn btn-sm btn-link text-danger" onclick="event.stopPropagation(); confirmarExclusaoTema(<?= $tema['id'] ?>, <?= js_attr($tema['titulo']) ?>)">
                                                                <i class="fas fa-trash-alt"></i>
                                                            </button>
                                                        <?php else: ?>
                                                            <button class="btn btn-sm btn-link text-secondary" disabled title="Tema compartilhado; apenas leitura para você">
                                                                <i class="fas fa-lock"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </li>
                                            <?php $contador++; endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <!-- Temas sem grupo -->
                        <?php if (!empty($temas_sem_grupo)): ?>
                            <div class="sem-grupo-section">
                                <div class="grupo-item shadow-sm opacity-75">
                                    <div class="grupo-header" onclick="toggleGrupo('sem-grupo')">
                                        <div class="grupo-titulo">
                                            <div class="grupo-icone" style="background-color: #6c757d">
                                                <i class="fas fa-folder"></i>
                                            </div>
                                            <div>
                                                <h5 class="mb-0">Sem Grupo</h5>
                                                <small class="text-muted">Temas não organizados</small>
                                            </div>
                                        </div>
                                        <div class="d-flex align-items-center gap-3">
                                            <span class="badge-count"><?= count($temas_sem_grupo) ?> temas</span>
                                            <button class="btn btn-sm btn-link text-dark" onclick="event.stopPropagation();">
                                                <i class="fas fa-chevron-right rotate-icon" id="icone-grupo-sem-grupo"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="grupo-conteudo" id="grupo-sem-grupo" style="display: none;">
                                        <ul class="list-group list-group-flush">
                                            <?php 
                                            $contador = 1;
                                            foreach ($temas_sem_grupo as $tema): 
                                            ?>
                                                <li class="list-group-item d-flex justify-content-between align-items-center">
                                                    <div class="w-100" onclick="window.location.href='gerenciar_arquivos_tema?tema_id=<?= $tema['id'] ?>'">
                                                        <div>
                                                            <span class="text-muted fw-bold me-2"><?= $contador ?>.</span>
                                                            <strong class="text-dark"><i class="fas fa-folder me-2"></i> <?= htmlspecialchars($tema['titulo']) ?></strong>
                                                        </div>
                                                        <small class="text-muted ms-4"><?= htmlspecialchars($tema['descricao'] ?: 'Sem descrição.') ?></small>
                                                    </div>
                                                    <div class="actions d-flex">
                                                        <?php if ($tema['professor_id'] == $professor_id): ?>
                                                            <button class="btn btn-sm btn-link text-primary me-2" onclick="event.stopPropagation(); editarTema(<?= $tema['id'] ?>, <?= js_attr($tema['titulo']) ?>, <?= js_attr($tema['descricao'] ?? '') ?>, <?= $tema['grupo_id'] ?: 'null' ?>)">
                                                                <i class="fas fa-edit"></i>
                                                            </button>
                                                            <button class="btn btn-sm btn-link text-warning me-2" onclick="event.stopPropagation(); abrirModalMover(<?= $tema['id'] ?>, <?= js_attr($tema['titulo']) ?>, <?= $tema['grupo_id'] ?: 'null' ?>)">
                                                                <i class="fas fa-arrows-alt"></i>
                                                            </button>
                                                            <button class="btn btn-sm btn-link text-danger" onclick="event.stopPropagation(); confirmarExclusaoTema(<?= $tema['id'] ?>, <?= js_attr($tema['titulo']) ?>)">
                                                                <i class="fas fa-trash-alt"></i>
                                                            </button>
                                                        <?php else: ?>
                                                            <button class="btn btn-sm btn-link text-secondary" disabled title="Tema compartilhado; apenas leitura para você">
                                                                <i class="fas fa-lock"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </li>
                                            <?php $contador++; endforeach; ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Editar Grupo -->
    <div class="modal fade" id="modalEditarGrupo" tabindex="-1">
        <div class="modal-dialog">
            <form action="gerenciar_conteudos" method="POST" class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title">Editar Grupo</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="acao_grupo" value="editar">
                    <input type="hidden" name="grupo_id" id="edit-grupo-id">
                    <div class="mb-3">
                        <label class="form-label">Nome do Grupo</label>
                        <input type="text" class="form-control" name="nome_grupo" id="edit-grupo-nome" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Descrição</label>
                        <input type="text" class="form-control" name="descricao_grupo" id="edit-grupo-descricao">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Cor</label>
                        <input type="color" class="form-control form-control-color" name="cor_grupo" id="edit-grupo-cor">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Ícone</label>
                        <select class="form-select" name="icone_grupo" id="edit-grupo-icone">
                            <?php foreach ($icones_disponiveis as $icone => $desc): ?>
                                <option value="<?= $icone ?>"><?= $desc ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-danger">Salvar Alterações</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Editar Tema -->
    <div class="modal fade" id="modalEditarTema" tabindex="-1">
        <div class="modal-dialog">
            <form action="gerenciar_conteudos" method="POST" class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title">Editar Tema</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="acao_tema" value="editar">
                    <input type="hidden" name="conteudo_id" id="edit-tema-id">
                    <div class="mb-3">
                        <label class="form-label">Título</label>
                        <input type="text" class="form-control" name="titulo" id="edit-tema-titulo" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Descrição</label>
                        <input type="text" class="form-control" name="descricao" id="edit-tema-descricao">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Grupo</label>
                        <select class="form-select" name="grupo_id" id="edit-tema-grupo">
                            <option value="">-- Sem grupo --</option>
                            <?php foreach ($grupos as $grupo): ?>
                                <option value="<?= $grupo['id'] ?>"><?= htmlspecialchars($grupo['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-danger">Salvar Alterações</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Mover Tema -->
    <div class="modal fade" id="modalMoverTema" tabindex="-1">
        <div class="modal-dialog">
            <form action="gerenciar_conteudos" method="POST" class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title">Mover Tema</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="mover_tema" value="1">
                    <input type="hidden" name="tema_id" id="mover-tema-id">
                    <p id="mover-tema-info" class="fw-bold"></p>
                    <div class="mb-3">
                        <label class="form-label">Selecione o grupo de destino</label>
                        <select class="form-select" name="grupo_destino" id="mover-grupo-destino">
                            <option value="">-- Sem grupo --</option>
                            <?php foreach ($grupos as $grupo): ?>
                                <option value="<?= $grupo['id'] ?>"><?= htmlspecialchars($grupo['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-danger">Mover</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
    <script>
        // Estado dos grupos (expandido/recolhido)
        let gruposExpandidos = JSON.parse(localStorage.getItem('gruposExpandidos')) || {};
        
        function toggleForm(tipo) {
            if (tipo === 'grupo') {
                var form = document.getElementById('formNovoGrupo');
                form.style.display = (form.style.display === 'none' || form.style.display === '') ? 'block' : 'none';
                document.getElementById('formNovoTema').style.display = 'none';
            } else {
                var form = document.getElementById('formNovoTema');
                form.style.display = (form.style.display === 'none' || form.style.display === '') ? 'block' : 'none';
                document.getElementById('formNovoGrupo').style.display = 'none';
            }
        }

        function abrirFormTema(grupoId) {
            document.getElementById('formNovoTema').style.display = 'block';
            var select = document.querySelector('select[name="grupo_id"]');
            if (select) {
                select.value = grupoId;
            }
        }

        function toggleGrupo(grupoId) {
            var grupoDiv = document.getElementById('grupo-' + grupoId);
            var icone = document.getElementById('icone-grupo-' + grupoId);
            
            if (grupoDiv.style.display === 'none' || grupoDiv.style.display === '') {
                grupoDiv.style.display = 'block';
                if (icone) icone.classList.add('expanded');
                gruposExpandidos[grupoId] = true;
            } else {
                grupoDiv.style.display = 'none';
                if (icone) icone.classList.remove('expanded');
                gruposExpandidos[grupoId] = false;
            }
            
            localStorage.setItem('gruposExpandidos', JSON.stringify(gruposExpandidos));
        }

        // Restaurar estado dos grupos ao carregar a página
        document.addEventListener('DOMContentLoaded', function() {
            <?php foreach ($grupos as $grupo): ?>
                if (gruposExpandidos[<?= $grupo['id'] ?>]) {
                    document.getElementById('grupo-<?= $grupo['id'] ?>').style.display = 'block';
                    var icone = document.getElementById('icone-grupo-<?= $grupo['id'] ?>');
                    if (icone) icone.classList.add('expanded');
                }
            <?php endforeach; ?>
            
            if (gruposExpandidos['sem-grupo']) {
                var grupoDiv = document.getElementById('grupo-sem-grupo');
                if (grupoDiv) {
                    grupoDiv.style.display = 'block';
                    var icone = document.getElementById('icone-grupo-sem-grupo');
                    if (icone) icone.classList.add('expanded');
                }
            }
        });

        // Funções para editar grupo
        function editarGrupo(id, nome, descricao, cor, icone) {
            document.getElementById('edit-grupo-id').value = id;
            document.getElementById('edit-grupo-nome').value = nome;
            document.getElementById('edit-grupo-descricao').value = descricao;
            document.getElementById('edit-grupo-cor').value = cor;
            
            var select = document.getElementById('edit-grupo-icone');
            for (var i = 0; i < select.options.length; i++) {
                if (select.options[i].value === icone) {
                    select.options[i].selected = true;
                    break;
                }
            }
            
            new bootstrap.Modal(document.getElementById('modalEditarGrupo')).show();
        }

        // Funções para editar tema
        function editarTema(id, titulo, descricao, grupoId) {
            document.getElementById('edit-tema-id').value = id;
            document.getElementById('edit-tema-titulo').value = titulo;
            document.getElementById('edit-tema-descricao').value = descricao;
            
            var select = document.getElementById('edit-tema-grupo');
            if (grupoId) {
                select.value = grupoId;
            } else {
                select.value = '';
            }
            
            new bootstrap.Modal(document.getElementById('modalEditarTema')).show();
        }

        // Funções para mover tema
        function abrirModalMover(id, titulo, grupoAtual) {
            document.getElementById('mover-tema-id').value = id;
            document.getElementById('mover-tema-info').textContent = 'Movendo: ' + titulo;
            
            var select = document.getElementById('mover-grupo-destino');
            if (grupoAtual) {
                select.value = grupoAtual;
            } else {
                select.value = '';
            }
            
            new bootstrap.Modal(document.getElementById('modalMoverTema')).show();
        }

        // Funções de confirmação
        function confirmarExclusaoGrupo(id, nome) {
            if (confirm("Deseja realmente excluir o grupo '" + nome + "'?\nOs temas serão movidos para 'Sem Grupo'.")) {
                window.location.href = 'gerenciar_conteudos?excluir_grupo=' + id;
            }
        }

        function confirmarExclusaoTema(id, titulo) {
            if (confirm("Deseja realmente excluir o tema '" + titulo + "'?")) {
                window.location.href = 'gerenciar_conteudos?excluir_tema=' + id;
            }
        }

        // Inicializar tooltips do Bootstrap
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    </script>
</body>
</html>