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

// --- LÓGICA DE CRIAÇÃO/EDIÇÃO DE TURMA ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['acao']) && ($_POST['acao'] == 'add_turma' || $_POST['acao'] == 'editar_turma')) {
    $nome_turma = $_POST['nome_turma'];
    $professor_id = $_POST['professor_id']; 
    $link_aula = $_POST['link_aula'] ?? null;
    $turma_id = $_POST['turma_id'] ?? null;
    $acao = $_POST['acao'];
    
    $inicio_turma = date('Y-m-d'); // Data atual como padrão
    
    try {
        if ($acao == 'add_turma') {
            $sql = "INSERT INTO turmas (nome_turma, professor_id, inicio_turma, link_aula) VALUES (:nome_turma, :professor_id, :inicio_turma, :link_aula)";
            $stmt = $pdo->prepare($sql);
            $mensagem = "Turma <strong>{$nome_turma}</strong> criada e associada com sucesso!";
        } else {
            $sql = "UPDATE turmas SET nome_turma = :nome_turma, professor_id = :professor_id, inicio_turma = :inicio_turma, link_aula = :link_aula WHERE id = :turma_id";
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':turma_id', $turma_id);
            $mensagem = "Turma <strong>{$nome_turma}</strong> atualizada com sucesso!";
        }
        
        $stmt->bindParam(':nome_turma', $nome_turma);
        $stmt->bindParam(':professor_id', $professor_id);
        $stmt->bindParam(':inicio_turma', $inicio_turma);
        $stmt->bindParam(':link_aula', $link_aula);
        $stmt->execute();
        $tipo_mensagem = 'success';
        if ($acao == 'add_turma') {
            registrar_auditoria('turma_criada', "Criou a turma {$nome_turma}", 'turma', $pdo->lastInsertId());
        } else {
            registrar_auditoria('turma_editada', "Editou a turma {$nome_turma}", 'turma', $turma_id);
        }

    } catch (Exception $e) {
        $mensagem = "Erro ao gerenciar turma: " . $e->getMessage();
        $tipo_mensagem = 'danger';
    }
}

// --- LÓGICA DE REMOÇÃO DE TURMA ---
elseif ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['acao']) && $_POST['acao'] == 'remover_turma') {
    $id_turma = $_POST['id_turma'];

    try {
        $stmt = $pdo->prepare("SELECT nome_turma FROM turmas WHERE id = ?");
        $stmt->execute([$id_turma]);
        $nome_turma_removida = $stmt->fetchColumn() ?: "#{$id_turma}";

        $sql = "DELETE FROM turmas WHERE id = :id_turma";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':id_turma', $id_turma);
        $stmt->execute();
        registrar_auditoria('turma_excluida', "Excluiu a turma {$nome_turma_removida}", 'turma', $id_turma);
        $mensagem = "Turma removida com sucesso! (Alunos associados foram removidos da turma)";
        $tipo_mensagem = 'success';
    } catch (Exception $e) {
        $mensagem = "Erro ao remover turma: " . $e->getMessage();
        $tipo_mensagem = 'danger';
    }
}

// --- CONSULTAS ---
$sql_turmas = "SELECT t.*, u.nome AS nome_professor, u.foto_perfil AS foto_professor
               FROM turmas t
               LEFT JOIN usuarios u ON t.professor_id = u.id
               ORDER BY t.nome_turma";
$turmas = $pdo->query($sql_turmas)->fetchAll(PDO::FETCH_ASSOC);

$sql_professores = "SELECT id, nome FROM usuarios WHERE tipo_usuario = 'professor' ORDER BY nome";
$professores = $pdo->query($sql_professores)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciar Turmas - Admin Risenglish</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha384-nRgPTkuX86pH8yjPJUAFuASXQSSl2/bBUiNV47vSYpKFxHJhbcrGnmlYpYJMeD7a" crossorigin="anonymous">
    <link rel="shortcut icon" href="../../LogoRisenglish.png" type="image/x-icon">
    <link rel="stylesheet" href="../../css/admin/base.css?v=<?= @filemtime(__DIR__ . '/../../css/admin/base.css') ?>">
    <link rel="stylesheet" href="../../css/admin/gerenciar_turmas.css?v=<?= @filemtime(__DIR__ . '/../../css/admin/gerenciar_turmas.css') ?>">
</head>
<body>

<div class="d-flex">
    <?php $paginaAtiva = 'turmas'; require '../includes/layout/admin_sidebar.php'; ?>

    <div class="main-content flex-grow-1">
        <h1 class="mb-4">Gerenciar Turmas</h1>
        
        <?php if ($mensagem): ?>
            <div class="alert alert-<?= $tipo_mensagem ?> alert-dismissible fade show" role="alert">
                <?= $mensagem ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <button class="btn btn-acao mb-4" data-bs-toggle="modal" data-bs-target="#modalAddTurma" onclick="resetForm()">
            <i class="fas fa-plus"></i> Criar Nova Turma
        </button>

        <div class="table-responsive">
            <table class="table table-striped table-bordered align-middle tabela-cartoes">
                <thead class="bg-light">
                    <tr>
                        <th>ID</th>
                        <th>Nome da Turma</th>
                        <th>Professor Responsável</th>
                        <th>Link da Aula</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($turmas)): ?>
                        <tr><td colspan="5" class="text-center">Nenhuma turma cadastrada.</td></tr>
                    <?php else: ?>
                        <?php foreach ($turmas as $turma): ?>
                        <tr>
                            <td><?= htmlspecialchars($turma['id']) ?></td>
                            <td><?= htmlspecialchars($turma['nome_turma']) ?></td>
                            <td>
                                <?php if (!empty($turma['nome_professor'])): ?>
                                    <?= avatar_com_nome($turma['nome_professor'], $turma['foto_professor'], 24) ?>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Aguardando Associação</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($turma['link_aula'])): ?>
                                    <a href="<?= htmlspecialchars($turma['link_aula']) ?>" target="_blank" class="btn btn-sm btn-outline-info">
                                        <i class="fas fa-link"></i> Acessar Aula
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted">Nenhum link</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="gerenciar_alunos_turmas?turma_id=<?= $turma['id'] ?>" class="btn btn-sm btn-outline-success me-2">
                                    <i class="fas fa-user-plus"></i> Alunos
                                </a>
                                <button class="btn btn-sm btn-outline-primary me-2" 
                                        onclick="openEditTurmaModal(<?= $turma['id'] ?>, <?= js_attr($turma['nome_turma']) ?>, <?= js_attr($turma['professor_id'] ?? '') ?>, <?= js_attr($turma['link_aula'] ?? '') ?>)">
                                    <i class="fas fa-edit"></i> Editar
                                </button>
                                <button class="btn btn-sm btn-outline-danger" 
                                        onclick="confirmRemove(<?= $turma['id'] ?>, <?= js_attr($turma['nome_turma']) ?>)">
                                    <i class="fas fa-trash-alt"></i> Remover
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalAddTurma" tabindex="-1" aria-labelledby="modalAddTurmaLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="modalAddTurmaLabel">Criar Nova Turma</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST" action="gerenciar_turmas">
        <div class="modal-body">
            <input type="hidden" name="acao" id="turma_acao" value="add_turma">
            <input type="hidden" name="turma_id" id="turma_id">
            
            <div class="mb-3">
                <label for="nome_turma" class="form-label">Nome da Turma</label>
                <input type="text" class="form-control" id="nome_turma" name="nome_turma" required>
            </div>
            
            <div class="mb-3">
                <label for="professor_id" class="form-label">Professor Responsável</label>
                <select class="form-select" id="professor_id" name="professor_id" required>
                    <option value="">Selecione um Professor</option>
                    <?php foreach ($professores as $professor): ?>
                        <option value="<?= $professor['id'] ?>"><?= htmlspecialchars($professor['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (empty($professores)): ?>
                    <small class="text-danger">Nenhum professor cadastrado. Cadastre um na seção Usuários.</small>
                <?php endif; ?>
            </div>

            <div class="mb-3">
                <label for="link_aula" class="form-label">Link da Aula (Opcional)</label>
                <input type="url" class="form-control" id="link_aula" name="link_aula" >
            </div>
            
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-acao" id="btn_salvar_turma">Salvar Turma</button>
        </div>
      </form>
    </div>
  </div>
</div>

<form id="formRemover" method="POST" action="gerenciar_turmas">
    <input type="hidden" name="acao" value="remover_turma">
    <input type="hidden" name="id_turma" id="remover_id_turma">
</form>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>

<script>
    function resetForm() {
        document.getElementById('modalAddTurmaLabel').innerText = 'Criar Nova Turma';
        document.getElementById('turma_acao').value = 'add_turma';
        document.getElementById('turma_id').value = '';
        document.getElementById('nome_turma').value = '';
        document.getElementById('professor_id').value = '';
        document.getElementById('link_aula').value = '';
        document.getElementById('btn_salvar_turma').innerText = 'Salvar Turma';
    }

    function openEditTurmaModal(id, nome, professorId, linkAula) {
        document.getElementById('modalAddTurmaLabel').innerText = `Editar Turma: ${nome}`;
        document.getElementById('turma_acao').value = 'editar_turma';
        document.getElementById('turma_id').value = id;
        document.getElementById('nome_turma').value = nome;
        document.getElementById('professor_id').value = professorId;
        document.getElementById('link_aula').value = linkAula;
        document.getElementById('btn_salvar_turma').innerText = 'Atualizar Turma';
        
        var myModal = new bootstrap.Modal(document.getElementById('modalAddTurma'));
        myModal.show();
    }
    
    function confirmRemove(id, nome) {
        if (confirm(`Tem certeza que deseja remover a turma "${nome}"? Esta ação removerá também os alunos associados a esta turma.`)) {
            document.getElementById('remover_id_turma').value = id;
            document.getElementById('formRemover').submit();
        }
    }
</script>
</body>
</html>