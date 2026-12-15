<?php
require_once '../includes/verifica_sessao.php';
require_once '../includes/conexao.php';
require_once '../includes/avatar.php';
require_once '../includes/auditoria.php';
require_once '../includes/uploads.php';

// Garante que apenas admin acessa esta página
if ($_SESSION['user_tipo'] !== 'admin') {
    header("Location: ../login?erro=acesso_negado");
    exit;
}

/** O usuário master (dono do sistema) não aparece nesta tela e não pode ser alterado por ela. */
function usuario_e_master(PDO $pdo, $id): bool
{
    $stmt = $pdo->prepare("SELECT tipo_usuario FROM usuarios WHERE id = ?");
    $stmt->execute([(int) $id]);
    return $stmt->fetchColumn() === 'master';
}

// Mesmo limite de tentativas usado em login.php ($MAX_TENTATIVAS)
const LOGIN_MAX_TENTATIVAS = 5;

/** Retorna até quando a conta está bloqueada por senha errada, ou null se não estiver. */
function usuario_bloqueado_ate(array $usuario): ?DateTime
{
    if ((int) ($usuario['tentativas_falhas'] ?? 0) < LOGIN_MAX_TENTATIVAS || empty($usuario['bloqueado_ate'])) {
        return null;
    }
    // login.php grava bloqueado_ate no horário de São Paulo
    $fuso = new DateTimeZone('America/Sao_Paulo');
    $ate = new DateTime($usuario['bloqueado_ate'], $fuso);
    return $ate > new DateTime('now', $fuso) ? $ate : null;
}

/** Célula de nome: avatar + nome e, só se a conta estiver bloqueada, o aviso com "Desbloquear". */
function celula_nome_usuario(array $usuario, string $nomeHtml): string
{
    $html = avatar_com_nome($usuario['nome'], $usuario['foto_perfil'] ?? null, 32, $nomeHtml);
    $ate = usuario_bloqueado_ate($usuario);
    if ($ate) {
        $html .= '<div class="usuario-bloqueado">'
            . '<i class="fas fa-lock" aria-hidden="true"></i> Bloqueado até ' . $ate->format('H:i') . ' · '
            . '<button type="button" class="btn-desbloquear" data-id="' . (int) $usuario['id'] . '"'
            . ' data-nome="' . htmlspecialchars($usuario['nome']) . '">Desbloquear</button>'
            . '</div>';
    }
    return $html;
}

// --- AJAX PARA BUSCAR ANEXOS DO USUÁRIO ---
if (isset($_GET['acao']) && $_GET['acao'] === 'buscar_anexos') {
    header('Content-Type: application/json');
    $user_id = (int)$_GET['usuario_id'];
    $stmt = $pdo->prepare("SELECT id, nome_arquivo, caminho_arquivo, DATE_FORMAT(data_upload, '%d/%m/%Y %H:%i') as data_upload FROM usuarios_anexos WHERE usuario_id = ? ORDER BY data_upload DESC");
    $stmt->execute([$user_id]);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

$mensagem = '';
$tipo_mensagem = '';
$termo_pesquisa = '';

// Garantir que a coluna 'nao_pagante' exista (criação automática se necessário)
try {
    $colCheck = $pdo->prepare("SHOW COLUMNS FROM usuarios LIKE 'nao_pagante'");
    $colCheck->execute();
    if ($colCheck->rowCount() === 0) {
        $pdo->exec("ALTER TABLE usuarios ADD COLUMN nao_pagante TINYINT(1) NOT NULL DEFAULT 0");
    }
} catch (Exception $e) {
    // Não interromper o fluxo se não for possível alterar a tabela aqui
}

// BUSCAR LISTA DE USUÁRIOS PARA O SELECT DE RESPONSÁVEL FINANCEIRO
try {
    $sql_resp = "SELECT id, nome FROM usuarios WHERE tipo_usuario = 'aluno' ORDER BY nome ASC";
    $stmt_resp = $pdo->query($sql_resp);
    $lista_usuarios = $stmt_resp->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $lista_usuarios = [];
}

// --- LÓGICA DE CRUD DE USUÁRIOS ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['acao']) && ($_POST['acao'] == 'add_usuario' || $_POST['acao'] == 'editar_usuario')) {
    $nome = $_POST['nome'];
    $email = $_POST['email'];
    $senha = $_POST['senha'];
    $tipo = $_POST['tipo_usuario'];
    $informacoes = $_POST['informacoes'] ?? '';
    
    $responsavel_id = $_POST['responsavel_financeiro_id'] ?? null;
    $nao_pagante_flag = 0;
    if ($responsavel_id === 'nao_pagante') {
        $nao_pagante_flag = 1;
        $responsavel_id = null;
    } else {
        if ($responsavel_id === '') $responsavel_id = null;
    }
    
    $usuario_id = $_POST['usuario_id'] ?? null;
    $acao = $_POST['acao'];

    try {
        if (empty($nome) || empty($email) || empty($tipo)) throw new Exception("Todos os campos obrigatórios (Nome, Email, Tipo) devem ser preenchidos.");
        if (!in_array($tipo, ['aluno', 'professor', 'admin'], true)) throw new Exception("Tipo de usuário inválido.");
        if ($acao == 'editar_usuario' && usuario_e_master($pdo, $usuario_id)) throw new Exception("Este usuário não pode ser alterado por aqui.");

        if ($acao == 'editar_usuario' && $responsavel_id == $usuario_id) {
            $responsavel_id = null;
        }

        if ($acao == 'add_usuario') {
            if (empty($senha)) throw new Exception("A senha é obrigatória para novos cadastros.");

            $sql_check = "SELECT id FROM usuarios WHERE email = :email";
            $stmt_check = $pdo->prepare($sql_check);
            $stmt_check->bindParam(':email', $email);
            $stmt_check->execute();
            if ($stmt_check->rowCount() > 0) throw new Exception("O email já está cadastrado.");

            $senha_hash = password_hash($senha, PASSWORD_DEFAULT);
            $sql = "INSERT INTO usuarios (nome, email, senha, tipo_usuario, informacoes, responsavel_financeiro_id, nao_pagante) VALUES (:nome, :email, :senha, :tipo_usuario, :informacoes, :resp_id, :nao_pagante)";
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':senha', $senha_hash);
            $stmt->bindParam(':informacoes', $informacoes);
            $stmt->bindParam(':resp_id', $responsavel_id);
            $stmt->bindParam(':nao_pagante', $nao_pagante_flag, PDO::PARAM_INT);
            $mensagem = "Usuário <strong>" . htmlspecialchars($nome, ENT_QUOTES, 'UTF-8') . "</strong> cadastrado como <strong>" . htmlspecialchars($tipo, ENT_QUOTES, 'UTF-8') . "</strong> com sucesso!";

        } else {
            $sql_parts = ["nome = :nome", "email = :email", "tipo_usuario = :tipo_usuario", "informacoes = :informacoes", "responsavel_financeiro_id = :resp_id", "nao_pagante = :nao_pagante"];
            if (!empty($senha)) {
                $senha_hash = password_hash($senha, PASSWORD_DEFAULT);
                $sql_parts[] = "senha = :senha";
            }
            $sql = "UPDATE usuarios SET " . implode(', ', $sql_parts) . " WHERE id = :usuario_id";
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':usuario_id', $usuario_id);
            $stmt->bindParam(':informacoes', $informacoes);
            $stmt->bindParam(':resp_id', $responsavel_id);
            $stmt->bindParam(':nao_pagante', $nao_pagante_flag, PDO::PARAM_INT);
            if (!empty($senha)) $stmt->bindParam(':senha', $senha_hash);
            $mensagem = "Usuário <strong>" . htmlspecialchars($nome, ENT_QUOTES, 'UTF-8') . "</strong> atualizado com sucesso!";
        }

        $stmt->bindParam(':nome', $nome);
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':tipo_usuario', $tipo);
        $stmt->execute();
        $tipo_mensagem = 'success';

        if ($acao == 'add_usuario') {
            registrar_auditoria('usuario_criado', "Criou o usuário {$nome} ({$tipo})", 'usuario', $pdo->lastInsertId());
        } else {
            registrar_auditoria('usuario_editado', "Editou o usuário {$nome} ({$tipo})", 'usuario', $usuario_id);
            if (!empty($senha)) {
                registrar_auditoria('senha_alterada', "Trocou a senha do usuário {$nome} ({$tipo}) pela tela de usuários", 'usuario', $usuario_id);
            }
        }

    } catch (Exception $e) {
        $mensagem = "Erro ao gerenciar usuário: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        $tipo_mensagem = 'danger';
    }
}

// --- LÓGICA DE REMOÇÃO DE USUÁRIO ---
elseif ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['acao']) && $_POST['acao'] == 'remover_usuario') {
    $id_usuario = $_POST['id_usuario'];

    try {
        if (usuario_e_master($pdo, $id_usuario)) throw new Exception("Este usuário não pode ser removido.");
        $descricao_usuario = auditoria_usuario((int) $id_usuario);

        // Arquivos do usuário no servidor: o banco apaga os registros em cascata,
        // mas os arquivos ficariam esquecidos na pasta de uploads.
        $stmt_foto = $pdo->prepare("SELECT foto_perfil FROM usuarios WHERE id = ?");
        $stmt_foto->execute([$id_usuario]);
        $foto_usuario = $stmt_foto->fetchColumn() ?: null;

        $stmt_arquivos = $pdo->prepare(
            "SELECT caminho_arquivo FROM usuarios_anexos WHERE usuario_id = :id
             UNION ALL
             SELECT caminho_arquivo FROM conteudos WHERE professor_id = :id AND caminho_arquivo LIKE 'uploads/%'"
        );
        $stmt_arquivos->execute([':id' => $id_usuario]);
        $arquivos_usuario = $stmt_arquivos->fetchAll(PDO::FETCH_COLUMN);

        $sql = "DELETE FROM usuarios WHERE id = :id_usuario";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':id_usuario', $id_usuario);
        $stmt->execute();
        $pdo->prepare("DELETE FROM usuarios_anexos WHERE usuario_id = ?")->execute([$id_usuario]);

        avatar_apagar($foto_usuario);
        foreach ($arquivos_usuario as $caminho) {
            upload_apagar_se_sem_uso((string) $caminho, '..'); // arquivos idênticos são compartilhados entre registros
        }
        registrar_auditoria('usuario_excluido', "Excluiu o usuário {$descricao_usuario}", 'usuario', $id_usuario);
        $mensagem = "Usuário removido com sucesso!";
        $tipo_mensagem = 'success';
    } catch (Exception $e) {
        $mensagem = "Erro ao remover usuário: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        $tipo_mensagem = 'danger';
    }
}

// --- LÓGICA PARA ATIVAR / DESATIVAR USUÁRIO ---
elseif ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['acao']) && $_POST['acao'] == 'toggle_status') {
    $id_usuario = $_POST['id_usuario_toggle'];

    try {
        if (usuario_e_master($pdo, $id_usuario)) throw new Exception("Este usuário não pode ser desativado.");
        $sql = "SELECT status FROM usuarios WHERE id = :id_usuario";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':id_usuario', $id_usuario);
        $stmt->execute();
        $current = $stmt->fetchColumn();
        $novo = ($current === 'ativo') ? 'desativado' : 'ativo';

        $sql = "UPDATE usuarios SET status = :novo WHERE id = :id_usuario";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':novo', $novo);
        $stmt->bindParam(':id_usuario', $id_usuario);
        $stmt->execute();

        registrar_auditoria('usuario_status', ($novo == 'ativo' ? 'Ativou' : 'Desativou') . ' o usuário ' . auditoria_usuario((int) $id_usuario), 'usuario', $id_usuario);
        $mensagem = "Usuário " . ($novo == 'ativo' ? 'ativado' : 'desativado') . " com sucesso!";
        $tipo_mensagem = 'success';
    } catch (Exception $e) {
        $mensagem = "Erro ao atualizar status: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        $tipo_mensagem = 'danger';
    }
}

// --- LÓGICA PARA DESBLOQUEAR USUÁRIO (bloqueio por tentativas de login) ---
elseif ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['acao']) && $_POST['acao'] == 'desbloquear_usuario') {
    try {
        $stmt = $pdo->prepare("UPDATE usuarios SET tentativas_falhas = 0, bloqueado_ate = NULL WHERE id = ?");
        $stmt->execute([(int) $_POST['id_usuario_desbloquear']]);
        registrar_auditoria('usuario_desbloqueado', 'Desbloqueou o usuário ' . auditoria_usuario((int) $_POST['id_usuario_desbloquear']), 'usuario', $_POST['id_usuario_desbloquear']);
        $mensagem = "Usuário desbloqueado. Ele já pode tentar entrar novamente.";
        $tipo_mensagem = 'success';
    } catch (Exception $e) {
        $mensagem = "Erro ao desbloquear usuário: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        $tipo_mensagem = 'danger';
    }
}

// --- LÓGICA PARA UPLOAD MÚLTIPLO DE ANEXOS ---
elseif ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['acao']) && $_POST['acao'] == 'upload_anexo') {
    $usuario_id = $_POST['usuario_id_anexo'];
    $arquivos = $_FILES['arquivos_anexo'];
    $total_sucesso = 0;
    $total_erros = 0;

    // Extensões permitidas para upload
    $extensoes_permitidas = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx'];
    // Tamanho máximo por tipo (PDF 40 MB, imagem 10 MB, Word e Excel 50 MB): ver includes/uploads.php
    $erros_tamanho = [];

    if (isset($arquivos['name']) && is_array($arquivos['name']) && !empty($arquivos['name'][0])) {
        $dir = '../uploads/anexos_usuarios/';
        // Cria a pasta (se preciso) e garante o .htaccess que bloqueia acesso direto
        upload_proteger_pastas_privadas();

        foreach ($arquivos['name'] as $key => $nome_original) {
            if ($arquivos['error'][$key] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($nome_original, PATHINFO_EXTENSION));
                
                // Valida extensão
                if (!in_array($ext, $extensoes_permitidas)) {
                    $total_erros++;
                    continue;
                }
                
                // Valida tamanho
                if ($erro_tamanho = upload_erro_tamanho($nome_original, (int) $arquivos['size'][$key])) {
                    $erros_tamanho[] = $erro_tamanho;
                    $total_erros++;
                    continue;
                }
                
                $novo_nome_fisico = time() . '_' . uniqid() . '.' . $ext;
                $caminho_destino = $dir . $novo_nome_fisico;
                
                if (move_uploaded_file($arquivos['tmp_name'][$key], $caminho_destino)) {
                    // Imagens são reduzidas; um arquivo idêntico já guardado é reaproveitado
                    upload_otimizar_imagem($caminho_destino);
                    $caminho_bd = 'uploads/anexos_usuarios/' . upload_reaproveitar_identico($caminho_destino);
                    $sql = "INSERT INTO usuarios_anexos (usuario_id, nome_arquivo, caminho_arquivo) VALUES (?, ?, ?)";
                    $pdo->prepare($sql)->execute([$usuario_id, $nome_original, $caminho_bd]);
                    $total_sucesso++;
                } else {
                    $total_erros++;
                }
            } else {
                $total_erros++;
            }
        }
        
        $aviso_tamanho = $erros_tamanho ? ' ' . htmlspecialchars(implode(' ', $erros_tamanho), ENT_QUOTES, 'UTF-8') : '';
        if ($total_sucesso > 0) {
            registrar_auditoria('anexo_enviado', "Enviou {$total_sucesso} anexo(s) para " . auditoria_usuario((int) $usuario_id), 'usuario', $usuario_id);
            $mensagem = "Upload concluído: $total_sucesso arquivo(s) adicionado(s) com sucesso!" . ($total_erros > 0 ? " Ocorreram $total_erros erro(s)." : "") . $aviso_tamanho;
            $tipo_mensagem = 'success';
        } else {
            $mensagem = "Nenhum arquivo pôde ser enviado. Verifique se os arquivos são do tipo permitido (PDF, JPG, PNG, DOC, DOCX, XLS, XLSX) e o tamanho (PDF até 40 MB; imagens até 10 MB; Word e Excel até 50 MB)." . $aviso_tamanho;
            $tipo_mensagem = 'danger';
        }
    } else {
        $mensagem = "Nenhum arquivo enviado ou ocorreu um erro no upload.";
        $tipo_mensagem = 'danger';
    }
}

// --- LÓGICA PARA EXCLUIR ANEXO ---
elseif ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['acao']) && $_POST['acao'] == 'excluir_anexo') {
    $anexo_id = $_POST['anexo_id_excluir'];
    
    try {
        $stmt = $pdo->prepare("SELECT caminho_arquivo, nome_arquivo, usuario_id FROM usuarios_anexos WHERE id = ?");
        $stmt->execute([$anexo_id]);
        $anexo = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($anexo) {
            $pdo->prepare("DELETE FROM usuarios_anexos WHERE id = ?")->execute([$anexo_id]);
            upload_apagar_se_sem_uso($anexo['caminho_arquivo'], '..');
            registrar_auditoria('anexo_excluido', "Excluiu o anexo \"{$anexo['nome_arquivo']}\" de " . auditoria_usuario((int) $anexo['usuario_id']), 'usuario', $anexo['usuario_id']);
            $mensagem = "Anexo removido com sucesso!";
            $tipo_mensagem = 'success';
        }
    } catch (Exception $e) {
        $mensagem = "Erro ao excluir anexo: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        $tipo_mensagem = 'danger';
    }
}


// --- VERIFICAR SE HÁ PESQUISA ---
if (isset($_GET['pesquisa']) && !empty(trim($_GET['pesquisa']))) {
    $termo_pesquisa = trim($_GET['pesquisa']);
    $termo_like = "%" . $termo_pesquisa . "%";
    
    // CONSULTA PROFESSORES
    $sql_professores = "SELECT id, nome, email, tipo_usuario, informacoes, status, responsavel_financeiro_id, foto_perfil, tentativas_falhas, bloqueado_ate 
                        FROM usuarios 
                        WHERE tipo_usuario = 'professor' 
                        AND (nome LIKE :termo OR email LIKE :termo OR informacoes LIKE :termo)
                        ORDER BY nome";
    $stmt_professores = $pdo->prepare($sql_professores);
    $stmt_professores->bindParam(':termo', $termo_like);
    $stmt_professores->execute();
    $professores = $stmt_professores->fetchAll(PDO::FETCH_ASSOC);
    
    // CONSULTA ALUNOS
    $sql_alunos = "SELECT u.id, u.nome, u.email, u.tipo_usuario, u.informacoes, u.status, u.responsavel_financeiro_id, u.foto_perfil, u.tentativas_falhas, u.bloqueado_ate, u.nao_pagante,
                          GROUP_CONCAT(t.nome_turma SEPARATOR ', ') AS turmas_associadas
                   FROM usuarios u
                   LEFT JOIN alunos_turmas at ON u.id = at.aluno_id
                   LEFT JOIN turmas t ON at.turma_id = t.id
                   WHERE u.tipo_usuario = 'aluno'
                   AND (u.nome LIKE :termo OR u.email LIKE :termo OR u.informacoes LIKE :termo)
                   GROUP BY u.id
                   ORDER BY u.nome";
    $stmt_alunos = $pdo->prepare($sql_alunos);
    $stmt_alunos->bindParam(':termo', $termo_like);
    $stmt_alunos->execute();
    $alunos = $stmt_alunos->fetchAll(PDO::FETCH_ASSOC);
} else {
    // CONSULTAS SEM PESQUISA
    $sql_professores = "SELECT id, nome, email, tipo_usuario, informacoes, status, responsavel_financeiro_id, foto_perfil, tentativas_falhas, bloqueado_ate FROM usuarios WHERE tipo_usuario = 'professor' ORDER BY nome";
    $professores = $pdo->query($sql_professores)->fetchAll(PDO::FETCH_ASSOC);

    $sql_alunos = "SELECT u.id, u.nome, u.email, u.tipo_usuario, u.informacoes, u.status, u.responsavel_financeiro_id, u.foto_perfil, u.tentativas_falhas, u.bloqueado_ate, u.nao_pagante, GROUP_CONCAT(t.nome_turma SEPARATOR ', ') AS turmas_associadas
                   FROM usuarios u
                   LEFT JOIN alunos_turmas at ON u.id = at.aluno_id
                   LEFT JOIN turmas t ON at.turma_id = t.id
                   WHERE u.tipo_usuario = 'aluno'
                   GROUP BY u.id
                   ORDER BY u.nome";
    $alunos = $pdo->query($sql_alunos)->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciar Usuários - Admin Risenglish</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha384-nRgPTkuX86pH8yjPJUAFuASXQSSl2/bBUiNV47vSYpKFxHJhbcrGnmlYpYJMeD7a" crossorigin="anonymous">
    <link rel="shortcut icon" href="../../LogoRisenglish.png" type="image/x-icon">
    <link rel="stylesheet" href="../../css/admin/base.css?v=<?= @filemtime(__DIR__ . '/../../css/admin/base.css') ?>">
    <link rel="stylesheet" href="../../css/admin/gerenciar_usuarios.css?v=<?= @filemtime(__DIR__ . '/../../css/admin/gerenciar_usuarios.css') ?>">
</head>
<body>

<div class="d-flex">
    <?php $paginaAtiva = 'usuarios'; require '../includes/layout/admin_sidebar.php'; ?>

    <div class="main-content flex-grow-1">
        <div class="page-header">
            <h1>Gerenciar Usuários</h1>
        </div>
        
        <?php if ($mensagem): ?>
            <div class="alert alert-<?= $tipo_mensagem ?> alert-dismissible fade show" role="alert">
                <?= $mensagem ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <button class="btn btn-acao mb-4" data-bs-toggle="modal" data-bs-target="#modalAddUsuario" onclick="resetForm()">
            <i class="fas fa-plus"></i> Cadastrar Novo Usuário (Prof/Aluno)
        </button>

        <div class="search-container">
            <form method="GET" action="" class="mb-0">
                <div class="search-input-group">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" 
                           name="pesquisa" 
                           class="form-control search-input" 
                           placeholder="Pesquisar por nome, email ou informações de usuários..." 
                           value="<?php echo htmlspecialchars($termo_pesquisa); ?>"
                           autocomplete="off">
                </div>
                
                <?php if (!empty($termo_pesquisa)): ?>
                    <div class="search-results-info mt-2">
                        <i class="fas fa-info-circle me-1"></i>
                        Pesquisando por: <strong>"<?php echo htmlspecialchars($termo_pesquisa); ?>"</strong>
                        <span class="badge ms-2"><?php echo (count($professores) + count($alunos)); ?> usuário(s) encontrado(s)</span>
                        <a href="gerenciar_usuarios" class="btn btn-sm btn-outline-secondary ms-2">
                            <i class="fas fa-times me-1"></i> Limpar Pesquisa
                        </a>
                    </div>
                <?php endif; ?>
            </form>
        </div>

        <ul class="nav nav-tabs mb-4" id="usuarioTab" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="professores-tab" data-bs-toggle="tab" data-bs-target="#professores" type="button" role="tab" aria-controls="professores" aria-selected="false">
                    Professores <span class="badge bg-secondary ms-1"><?php echo count($professores); ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="alunos-tab" data-bs-toggle="tab" data-bs-target="#alunos" type="button" role="tab" aria-controls="alunos" aria-selected="true">
                    Alunos <span class="badge bg-secondary ms-1"><?php echo count($alunos); ?></span>
                </button>
            </li>
        </ul>

        <div class="tab-content" id="usuarioTabContent">
            <div class="tab-pane fade show active" id="professores" role="tabpanel" aria-labelledby="professores-tab">
                <h3>Professores <?php if (!empty($termo_pesquisa)): ?><small class="text-muted">(Resultados da pesquisa)</small><?php endif; ?></h3>
                
                <?php if (empty($professores) && !empty($termo_pesquisa)): ?>
                    <div class="no-results">
                        <i class="fas fa-search"></i>
                        <h4 class="mt-3">Nenhum professor encontrado</h4>
                        <p class="text-muted">Não encontramos professores com o termo "<?php echo htmlspecialchars($termo_pesquisa); ?>"</p>
                    </div>
                <?php elseif (empty($professores)): ?>
                    <div class="alert alert-info">
                        Nenhum professor cadastrado.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered align-middle tabela-cartoes">
                            <thead class="bg-light">
                                <tr>
                                    <th>Nome</th>
                                    <th>Email</th>
                                    <th>Informações</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($professores as $professor): 
                                    $nome_professor = htmlspecialchars($professor['nome']);
                                    $email_professor = htmlspecialchars($professor['email']);
                                    $informacoes_professor = htmlspecialchars($professor['informacoes'] ?: 'Sem informações adicionais');
                                    
                                    if (!empty($termo_pesquisa)) {
                                        $termo_highlight = preg_quote(htmlspecialchars($termo_pesquisa), '/');
                                        $nome_professor = preg_replace("/($termo_highlight)/i", '<mark class="bg-warning">$1</mark>', $nome_professor);
                                        $email_professor = preg_replace("/($termo_highlight)/i", '<mark class="bg-warning">$1</mark>', $email_professor);
                                        $informacoes_professor = preg_replace("/($termo_highlight)/i", '<mark class="bg-warning">$1</mark>', $informacoes_professor);
                                    }
                                ?>
                                <tr>
                                    <td><?= celula_nome_usuario($professor, $nome_professor) ?></td>
                                    <td><?= $email_professor ?></td>
                                    <td>
                                        <div class="informacoes-text">
                                            <?= $informacoes_professor ?>
                                        </div>
                                    </td>
                                    <td style="min-width: 180px;">
                                        <button class="btn btn-sm btn-outline-info me-1" 
                                                onclick="openAnexosModal(<?= $professor['id'] ?>, <?= js_attr($professor['nome']) ?>)" 
                                                title="Gerenciar Anexos">
                                            <i class="fas fa-paperclip"></i>
                                        </button>

                                        <button class="btn btn-sm btn-outline-primary me-1" 
                                                onclick="openEditUsuarioModal(<?= htmlspecialchars(substr(json_encode([(int) $professor['id'], $professor['nome'], $professor['email'], $professor['tipo_usuario'], $professor['informacoes'] ?? '', (string) ($professor['responsavel_financeiro_id'] ?? '')]), 1, -1), ENT_QUOTES) ?>)"
                                                title="Editar">
                                            <i class="fas fa-edit"></i>
                                        </button>

                                        <button class="btn btn-sm btn-outline-dark me-1" 
                                                onclick="confirmToggle(<?= $professor['id'] ?>, <?= js_attr($professor['nome']) ?>, <?= js_attr($professor['status']) ?>)"
                                                title="<?= $professor['status'] == 'ativo' ? 'Desativar' : 'Ativar' ?>">
                                            <?php if ($professor['status'] == 'ativo'): ?>
                                                <i class="fas fa-user-slash"></i>
                                            <?php else: ?>
                                                <i class="fas fa-user-check"></i>
                                            <?php endif; ?>
                                        </button>

                                        <button class="btn btn-sm btn-outline-danger" 
                                                onclick="confirmRemove(<?= $professor['id'] ?>, <?= js_attr($professor['nome']) ?>)"
                                                title="Remover">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="tab-pane fade" id="alunos" role="tabpanel" aria-labelledby="alunos-tab">
                <h3>Alunos <?php if (!empty($termo_pesquisa)): ?><small class="text-muted">(Resultados da pesquisa)</small><?php endif; ?></h3>
                
                <?php if (empty($alunos) && !empty($termo_pesquisa)): ?>
                    <div class="no-results">
                        <i class="fas fa-search"></i>
                        <h4 class="mt-3">Nenhum aluno encontrado</h4>
                        <p class="text-muted">Não encontramos alunos com o termo "<?php echo htmlspecialchars($termo_pesquisa); ?>"</p>
                    </div>
                <?php elseif (empty($alunos)): ?>
                    <div class="alert alert-info">
                        Nenhum aluno cadastrado.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered align-middle tabela-cartoes">
                            <thead class="bg-light">
                                <tr>
                                    <th>Nome</th>
                                    <th>Email</th>
                                    <th>Informações</th>
                                    <th>Turmas</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($alunos as $aluno): 
                                    $nome_aluno = htmlspecialchars($aluno['nome']);
                                    $email_aluno = htmlspecialchars($aluno['email']);
                                    $informacoes_aluno = htmlspecialchars($aluno['informacoes'] ?: 'Sem informações adicionais');
                                    $turmas_aluno = htmlspecialchars($aluno['turmas_associadas'] ?: 'Nenhuma');
                                    
                                    if (!empty($termo_pesquisa)) {
                                        $termo_highlight = preg_quote(htmlspecialchars($termo_pesquisa), '/');
                                        $nome_aluno = preg_replace("/($termo_highlight)/i", '<mark class="bg-warning">$1</mark>', $nome_aluno);
                                        $email_aluno = preg_replace("/($termo_highlight)/i", '<mark class="bg-warning">$1</mark>', $email_aluno);
                                        $informacoes_aluno = preg_replace("/($termo_highlight)/i", '<mark class="bg-warning">$1</mark>', $informacoes_aluno);
                                        $turmas_aluno = preg_replace("/($termo_highlight)/i", '<mark class="bg-warning">$1</mark>', $turmas_aluno);
                                    }
                                ?>
                                <tr>
                                    <td><?= celula_nome_usuario($aluno, $nome_aluno) ?></td>
                                    <td><?= $email_aluno ?></td>
                                    <td>
                                        <div class="informacoes-text">
                                            <?= $informacoes_aluno ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary"><?= $turmas_aluno ?></span>
                                    </td>
                                    <td style="min-width: 180px;">
                                        <button class="btn btn-sm btn-outline-info me-1" 
                                                onclick="openAnexosModal(<?= $aluno['id'] ?>, <?= js_attr($aluno['nome']) ?>)" 
                                                title="Gerenciar Anexos">
                                            <i class="fas fa-paperclip"></i>
                                        </button>

                                        <button class="btn btn-sm btn-outline-primary me-1" 
                                                onclick="openEditUsuarioModal(<?= htmlspecialchars(substr(json_encode([(int) $aluno['id'], $aluno['nome'], $aluno['email'], $aluno['tipo_usuario'], $aluno['informacoes'] ?? '', !empty($aluno['nao_pagante']) ? 'nao_pagante' : (string) ($aluno['responsavel_financeiro_id'] ?? '')]), 1, -1), ENT_QUOTES) ?>)"
                                                title="Editar">
                                            <i class="fas fa-edit"></i>
                                        </button>

                                        <button class="btn btn-sm btn-outline-dark me-1" 
                                                onclick="confirmToggle(<?= $aluno['id'] ?>, <?= js_attr($aluno['nome']) ?>, <?= js_attr($aluno['status']) ?>)"
                                                title="<?= $aluno['status'] == 'ativo' ? 'Desativar' : 'Ativar' ?>">
                                            <?php if ($aluno['status'] == 'ativo'): ?>
                                                <i class="fas fa-user-slash"></i>
                                            <?php else: ?>
                                                <i class="fas fa-user-check"></i>
                                            <?php endif; ?>
                                        </button>

                                        <button class="btn btn-sm btn-outline-danger" 
                                                onclick="confirmRemove(<?= $aluno['id'] ?>, <?= js_attr($aluno['nome']) ?>)"
                                                title="Remover">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalAddUsuario" tabindex="-1" aria-labelledby="modalAddUsuarioLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="modalAddUsuarioLabel">Cadastrar Novo Usuário</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST" action="gerenciar_usuarios">
        <div class="modal-body">
            <input type="hidden" name="acao" id="usuario_acao" value="add_usuario">
            <input type="hidden" name="usuario_id" id="usuario_id">
            
            <div class="mb-3">
                <label for="tipo_usuario" class="form-label">Tipo de Usuário</label>
                <select class="form-select" id="tipo_usuario" name="tipo_usuario" required>
                    <option value="">Selecione o Tipo</option>
                    <option value="professor">Professor</option>
                    <option value="aluno">Aluno</option>
                </select>
            </div>
            
            <div class="mb-3" id="responsavel_group" style="display: none;">
                <label for="responsavel_financeiro_id" class="form-label">Responsável Financeiro (Opcional)</label>
                <select class="form-select" id="responsavel_financeiro_id" name="responsavel_financeiro_id">
                    <option value="">O próprio usuário paga</option>
                    <option value="nao_pagante">Não Pagante</option>
                    <?php foreach ($lista_usuarios as $u): ?>
                        <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">Selecione quem paga a mensalidade deste usuário (ex: pai/mãe ou marido).</div>
            </div>
            
            <div class="mb-3">
                <label for="nome" class="form-label">Nome</label>
                <input type="text" class="form-control" id="nome" name="nome" required>
            </div>
            
            <div class="mb-3">
                <label for="email" class="form-label">Email</label>
                <input type="email" class="form-control" id="email" name="email" required>
            </div>

            <div class="mb-3">
                <label for="informacoes" class="form-label">Informações Adicionais</label>
                <textarea class="form-control form-textarea" id="informacoes" name="informacoes" rows="3" placeholder="Adicione informações relevantes sobre o usuário (ex: nível de inglês, observações, etc.)"></textarea>
            </div>

            <div class="mb-3">
                <label for="senha" class="form-label" id="label_senha">Senha (Obrigatória para novo. Deixe vazio para manter a atual)</label>
                <input type="password" class="form-control" id="senha" name="senha">
            </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-acao" id="btn_salvar_usuario">Salvar Usuário</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="modalAnexos" tabindex="-1" aria-labelledby="modalAnexosLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="modalAnexosTitle">Anexos do Usuário</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        
        <h6 class="mb-3 text-secondary">Documentos Atuais</h6>
        <div id="lista_anexos" class="mb-4">
            <div class="text-center"><div class="spinner-border text-primary" role="status"></div></div>
        </div>

        <hr>

        <h6 class="mb-3 text-secondary">Adicionar Novo(s) Anexo(s)</h6>
        <form method="POST" action="gerenciar_usuarios" enctype="multipart/form-data">
            <input type="hidden" name="acao" value="upload_anexo">
            <input type="hidden" name="usuario_id_anexo" id="usuario_id_anexo">
            
            <div class="mb-3">
                <label class="form-label small">Selecione um ou vários arquivos</label>
                <input type="file" class="form-control form-control-sm" name="arquivos_anexo[]" multiple required>
                <div class="form-text" style="font-size: 0.75rem;">O nome original do arquivo será salvo como título. PDF até 40 MB; imagens até 10 MB; Word e Excel até 50 MB.</div>
            </div>
            <button type="submit" class="btn btn-sm btn-acao w-100"><i class="fas fa-upload me-1"></i> Fazer Upload</button>
        </form>

      </div>
    </div>
  </div>
</div>

<form id="formRemover" method="POST" action="gerenciar_usuarios">
    <input type="hidden" name="acao" value="remover_usuario">
    <input type="hidden" name="id_usuario" id="remover_id_usuario">
</form>

<form id="formToggleStatus" method="POST" action="gerenciar_usuarios">
    <input type="hidden" name="acao" value="toggle_status">
    <input type="hidden" name="id_usuario_toggle" id="id_usuario_toggle">
</form>

<form id="formDesbloquear" method="POST" action="gerenciar_usuarios">
    <input type="hidden" name="acao" value="desbloquear_usuario">
    <input type="hidden" name="id_usuario_desbloquear" id="id_usuario_desbloquear">
</form>

<form id="formExcluirAnexo" method="POST" action="gerenciar_usuarios">
    <input type="hidden" name="acao" value="excluir_anexo">
    <input type="hidden" name="anexo_id_excluir" id="anexo_id_excluir">
</form>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script>
    function resetForm() {
        document.getElementById('modalAddUsuarioLabel').innerText = 'Cadastrar Novo Usuário';
        document.getElementById('usuario_acao').value = 'add_usuario';
        document.getElementById('usuario_id').value = '';
        document.getElementById('nome').value = '';
        document.getElementById('email').value = '';
        document.getElementById('tipo_usuario').value = ''; 
        document.getElementById('responsavel_financeiro_id').value = ''; 
        document.getElementById('informacoes').value = '';
        document.getElementById('senha').value = '';
        document.getElementById('label_senha').innerText = 'Senha (Obrigatória para novo)';
        document.getElementById('btn_salvar_usuario').innerText = 'Salvar Usuário';
        document.getElementById('email').disabled = false;
        
        document.getElementById('senha').setAttribute('required', 'required');
        toggleResponsavelVisibility();
    }

    function openEditUsuarioModal(id, nome, email, tipo, informacoes, responsavelId) {
        document.getElementById('modalAddUsuarioLabel').innerText = `Editar Usuário: ${nome}`;
        document.getElementById('usuario_acao').value = 'editar_usuario';
        document.getElementById('usuario_id').value = id;
        document.getElementById('nome').value = nome;
        document.getElementById('email').value = email;
        document.getElementById('tipo_usuario').value = tipo;
        document.getElementById('responsavel_financeiro_id').value = responsavelId || ''; 
        document.getElementById('informacoes').value = informacoes || '';
        document.getElementById('senha').value = '';
        document.getElementById('label_senha').innerText = 'Nova Senha (Deixe vazio para manter a atual)';
        document.getElementById('btn_salvar_usuario').innerText = 'Atualizar Usuário';
        document.getElementById('email').disabled = false;
        
        document.getElementById('senha').removeAttribute('required'); 
        toggleResponsavelVisibility();
        
        var myModal = new bootstrap.Modal(document.getElementById('modalAddUsuario'));
        myModal.show();
    }

    // Escapa texto antes de inserir com innerHTML (nome do arquivo vem do upload)
    function escapeHtmlAnexo(texto) {
        return String(texto ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function openAnexosModal(userId, userName) {
        document.getElementById('modalAnexosTitle').innerText = `Anexos: ${userName}`;
        document.getElementById('usuario_id_anexo').value = userId;
        
        const lista = document.getElementById('lista_anexos');
        lista.innerHTML = '<div class="text-center"><div class="spinner-border text-primary" role="status"></div></div>';
        
        fetch(`gerenciar_usuarios?acao=buscar_anexos&usuario_id=${userId}`)
            .then(res => res.json())
            .then(data => {
                if (data.length === 0) {
                    lista.innerHTML = '<p class="text-muted small text-center mb-0">Nenhum anexo encontrado.</p>';
                } else {
                    let html = '<ul class="list-group">';
                    data.forEach(anexo => {
                        html += `
                            <li class="list-group-item d-flex justify-content-between align-items-center py-2">
                                <div class="text-truncate me-2">
                                    <a href="baixar_anexo?id=${Number(anexo.id) || 0}" target="_blank" class="text-decoration-none">
                                        <i class="fas fa-file-alt text-primary me-2"></i><strong>${escapeHtmlAnexo(anexo.nome_arquivo)}</strong>
                                    </a>
                                    <br><small class="text-muted" style="font-size: 0.7rem;">Adicionado em: ${escapeHtmlAnexo(anexo.data_upload)}</small>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="excluirAnexo(${Number(anexo.id) || 0})" title="Excluir">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </li>
                        `;
                    });
                    html += '</ul>';
                    lista.innerHTML = html;
                }
            })
            .catch(error => {
                lista.innerHTML = '<p class="text-danger small">Erro ao carregar anexos.</p>';
            });
            
        var myModal = new bootstrap.Modal(document.getElementById('modalAnexos'));
        myModal.show();
    }

    function excluirAnexo(id) {
        if(confirm('Tem certeza que deseja excluir permanentemente este anexo?')) {
            document.getElementById('anexo_id_excluir').value = id;
            document.getElementById('formExcluirAnexo').submit();
        }
    }
    
    function toggleResponsavelVisibility() {
        var tipo = document.getElementById('tipo_usuario').value;
        var group = document.getElementById('responsavel_group');
        var select = document.getElementById('responsavel_financeiro_id');
        if (!group || !select) return;
        if (tipo === 'aluno') {
            group.style.display = '';
        } else {
            group.style.display = 'none';
            select.value = '';
        }
    }
    
    function confirmRemove(id, nome) {
        if (confirm(`Tem certeza que deseja remover o usuário "${nome}"? Esta ação é irreversível e removerá todas as associações.`)) {
            document.getElementById('remover_id_usuario').value = id;
            document.getElementById('formRemover').submit();
        }
    }
    
    function confirmToggle(id, nome, status) {
        var acaoText = (status === 'ativo') ? 'desativar' : 'ativar';
        if (confirm(`Deseja realmente ${acaoText} o usuário "${nome}"?`)) {
            document.getElementById('id_usuario_toggle').value = id;
            document.getElementById('formToggleStatus').submit();
        }
    }
    
    document.querySelectorAll('.btn-desbloquear').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (confirm(`Desbloquear "${btn.dataset.nome}"? O contador de senhas erradas será zerado.`)) {
                document.getElementById('id_usuario_desbloquear').value = btn.dataset.id;
                document.getElementById('formDesbloquear').submit();
            }
        });
    });

    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.querySelector('input[name="pesquisa"]');
        if (searchInput && searchInput.value) {
            searchInput.focus();
            searchInput.setSelectionRange(searchInput.value.length, searchInput.value.length);
        }
        var tipoSelect = document.getElementById('tipo_usuario');
        if (tipoSelect) {
            tipoSelect.addEventListener('change', toggleResponsavelVisibility);
        }
        toggleResponsavelVisibility();
    });
</script>
<?= upload_script_aviso() ?>
</body>
</html>