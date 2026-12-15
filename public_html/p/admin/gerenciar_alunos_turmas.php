<?php
require_once '../includes/verifica_sessao.php';
require_once '../includes/conexao.php';
require_once '../includes/auditoria.php';
require_once '../includes/avatar.php';

// Garante que apenas admin acessa esta página
if ($_SESSION['user_tipo'] !== 'admin') {
    header("Location: ../login?erro=acesso_negado");
    exit;
}

$mensagem = '';
$tipo_mensagem = '';
$turma_id = $_GET['turma_id'] ?? null;

if (empty($turma_id) || !is_numeric($turma_id)) {
    header("Location: gerenciar_turmas"); 
    exit;
}

$sql_turma = "SELECT nome_turma, professor_id FROM turmas WHERE id = :turma_id";
$stmt_turma = $pdo->prepare($sql_turma);
$stmt_turma->bindParam(':turma_id', $turma_id);
$stmt_turma->execute();
$turma_info = $stmt_turma->fetch(PDO::FETCH_ASSOC);

if (!$turma_info) {
    header("Location: gerenciar_turmas");
    exit;
}
$nome_turma = $turma_info['nome_turma'];

// --- LÓGICA DE ASSOCIAÇÃO/DESASSOCIAÇÃO DE ALUNOS ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['acao']) && $_POST['acao'] == 'associar_alunos') {
    $alunos_selecionados = $_POST['alunos_selecionados'] ?? [];

    try {
        $pdo->beginTransaction();

        $sql_delete = "DELETE FROM alunos_turmas WHERE turma_id = :turma_id";
        $stmt_delete = $pdo->prepare($sql_delete);
        $stmt_delete->bindParam(':turma_id', $turma_id);
        $stmt_delete->execute();

        if (!empty($alunos_selecionados)) {
            $sql_insert = "INSERT INTO alunos_turmas (aluno_id, turma_id) VALUES (:aluno_id, :turma_id)";
            $stmt_insert = $pdo->prepare($sql_insert);
            $stmt_insert->bindParam(':turma_id', $turma_id);
            
            foreach ($alunos_selecionados as $aluno_id) {
                if (is_numeric($aluno_id)) {
                    $stmt_insert->bindParam(':aluno_id', $aluno_id);
                    $stmt_insert->execute();
                }
            }
        }
        
        $pdo->commit();
        registrar_auditoria('alunos_turma', "Atualizou os alunos da turma {$nome_turma} (" . count($alunos_selecionados) . " aluno(s))", 'turma', $turma_id);
        $mensagem = "Alunos da turma <strong>{$nome_turma}</strong> atualizados com sucesso!";
        $tipo_mensagem = 'success';

    } catch (Exception $e) {
        $pdo->rollBack();
        $mensagem = "Erro ao associar alunos à turma: " . $e->getMessage();
        $tipo_mensagem = 'danger';
    }
}

// --- CONSULTAS ---
$sql_todos_alunos = "SELECT id, nome, foto_perfil FROM usuarios WHERE tipo_usuario = 'aluno' ORDER BY nome";
$todos_alunos = $pdo->query($sql_todos_alunos)->fetchAll(PDO::FETCH_ASSOC);

$sql_alunos_associados = "SELECT u.id, u.nome, u.foto_perfil
                          FROM usuarios u
                          JOIN alunos_turmas at ON u.id = at.aluno_id
                          WHERE at.turma_id = :turma_id
                          ORDER BY u.nome";
$stmt_alunos_associados = $pdo->prepare($sql_alunos_associados);
$stmt_alunos_associados->bindParam(':turma_id', $turma_id);
$stmt_alunos_associados->execute();
$alunos_associados = $stmt_alunos_associados->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciar Alunos - <?= htmlspecialchars($nome_turma) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha384-nRgPTkuX86pH8yjPJUAFuASXQSSl2/bBUiNV47vSYpKFxHJhbcrGnmlYpYJMeD7a" crossorigin="anonymous">
    <link rel="shortcut icon" href="../../LogoRisenglish.png" type="image/x-icon">
    <link rel="stylesheet" href="../../css/admin/base.css?v=<?= @filemtime(__DIR__ . '/../../css/admin/base.css') ?>">
    <link rel="stylesheet" href="../../css/admin/gerenciar_alunos_turmas.css?v=<?= @filemtime(__DIR__ . '/../../css/admin/gerenciar_alunos_turmas.css') ?>">
</head>
<body>

<div class="d-flex">
    <?php $paginaAtiva = 'turmas'; require '../includes/layout/admin_sidebar.php'; ?>

    <div class="main-content flex-grow-1">
        <h1 class="mb-4">Gerenciando Alunos da Turma: <strong><?= htmlspecialchars($nome_turma) ?></strong></h1>

        <p><a href="gerenciar_turmas" style="color: var(--cor-secundaria); text-decoration: none;">
            <i class="fas fa-arrow-left me-2"></i> Voltar para Gerenciar Turmas
        </a></p>
        
        <?php if ($mensagem): ?>
            <div class="alert alert-<?= $tipo_mensagem ?> alert-dismissible fade show" role="alert">
                <?= $mensagem ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <button class="btn btn-acao mb-4" data-bs-toggle="modal" data-bs-target="#modalAssociarAlunos">
            <i class="fas fa-user-plus"></i> Gerenciar Alunos na Turma
        </button>

        <h3>Alunos Atualmente Matriculados</h3>
        
        <div class="table-responsive">
            <table class="table table-striped table-bordered align-middle tabela-cartoes">
                <thead class="bg-light">
                    <tr>
                        <th>Nome do Aluno</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($alunos_associados)): ?>
                        <tr><td colspan="2" class="text-center">Nenhum aluno está associado a esta turma.</td></tr>
                    <?php else: ?>
                        <?php foreach ($alunos_associados as $aluno): ?>
                        <tr>
                            <td><?= avatar_com_nome($aluno['nome'], $aluno['foto_perfil'], 28) ?></td>
                            <td><span class="badge bg-success">Matriculado</span></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalAssociarAlunos" tabindex="-1" aria-labelledby="modalAssociarAlunosLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalAssociarAlunosLabel">Gerenciar Alunos na Turma: <?= htmlspecialchars($nome_turma) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="gerenciar_alunos_turmas?turma_id=<?= $turma_id ?>">
                <div class="modal-body">
                    <input type="hidden" name="acao" value="associar_alunos">
                    
                    <p>Selecione todos os alunos que devem estar nesta turma. Os alunos desmarcados serão removidos.</p>
                    
                    <div id="lista_alunos_checkbox">
                        <?php if (empty($todos_alunos)): ?>
                            <p class="text-danger">Nenhum aluno foi cadastrado. Cadastre alunos na seção Usuários.</p>
                        <?php else: ?>
                            <?php 
                            $ids_associados = array_column($alunos_associados, 'id');
                            
                            foreach ($todos_alunos as $aluno): ?>
                            <div class="form-check mb-2">
                                <input class="form-check-input aluno-checkbox" type="checkbox" name="alunos_selecionados[]" value="<?= $aluno['id'] ?>" id="aluno_<?= $aluno['id'] ?>"
                                    <?php if (in_array($aluno['id'], $ids_associados)): ?> checked <?php endif; ?>>
                                <label class="form-check-label" for="aluno_<?= $aluno['id'] ?>">
                                    <?= avatar_com_nome($aluno['nome'], $aluno['foto_perfil'], 24) ?>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-acao">Salvar Matrículas</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>