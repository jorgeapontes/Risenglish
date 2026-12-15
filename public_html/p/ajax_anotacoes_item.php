<?php
require_once __DIR__ . '/includes/sessao.php';
iniciar_sessao();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/includes/conexao.php';

$user_id = $_SESSION['user_id'] ?? null;
$user_tipo = $_SESSION['user_tipo'] ?? null;
$user_nome = $_SESSION['user_nome'] ?? 'Usuário';

if (!$user_id) {
    echo json_encode(['success' => false, 'error' => 'Não autenticado']);
    exit;
}

// Só aluno e professor usam as anotações (o admin só visualiza a aula, sem editar).
// Antes, qualquer outro perfil caía no ramo do professor e passava sem checagem em edit/delete.
if (!in_array($user_tipo, ['aluno', 'professor'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Acesso negado']);
    exit;
}

$acao = $_POST['acao'] ?? $_GET['acao'] ?? '';

try {
    if ($acao === 'create') {
        $aula_id = $_POST['aula_id'] ?? null;
        $conteudo = trim($_POST['conteudo'] ?? '');
        if (!$aula_id || $conteudo === '') throw new Exception('Dados inválidos');

        // Buscar informações da aula, turma e do professor
        $sql_aula_info = "SELECT a.professor_id, a.turma_id, a.titulo_aula, t.nome_turma
                          FROM aulas a
                          JOIN turmas t ON a.turma_id = t.id
                          WHERE a.id = :aula_id";
        $stmt_aula = $pdo->prepare($sql_aula_info);
        $stmt_aula->execute([':aula_id' => $aula_id]);
        $aula_info = $stmt_aula->fetch(PDO::FETCH_ASSOC);

        if (!$aula_info) throw new Exception('Aula não encontrada');

        $professor_id = $aula_info['professor_id'];
        $turma_id = $aula_info['turma_id'];
        $titulo_aula = $aula_info['titulo_aula'];
        $nome_turma = $aula_info['nome_turma'];

        // Garante que o professor logado é o dono desta aula
        if ($user_tipo === 'professor' && (int) $professor_id !== (int) $user_id) {
            throw new Exception('Permissão negada: esta aula não pertence a você');
        }

        // garantir thread
        $sql_thread = "SELECT id, aluno_id FROM anotacoes_aula WHERE aula_id = :aula_id AND aluno_id = :aluno_id";
        $stmt = $pdo->prepare($sql_thread);
        $sql_matricula = "SELECT COUNT(*) FROM alunos_turmas WHERE turma_id = :turma_id AND aluno_id = :aluno_id";

        if ($user_tipo === 'aluno') {
            // Garante que o aluno está matriculado na turma desta aula
            $stmt_mat = $pdo->prepare($sql_matricula);
            $stmt_mat->execute([':turma_id' => $turma_id, ':aluno_id' => $user_id]);
            if ((int) $stmt_mat->fetchColumn() === 0) {
                throw new Exception('Permissão negada: você não está matriculado nesta turma');
            }

            $stmt->execute([':aula_id' => $aula_id, ':aluno_id' => $user_id]);
            $thread = $stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            // professor must provide aluno_id
            $aluno_id = $_POST['aluno_id'] ?? null;
            if (!$aluno_id) throw new Exception('aluno_id necessário para professor');

            // Garante que o aluno informado está matriculado na turma desta aula
            $stmt_mat = $pdo->prepare($sql_matricula);
            $stmt_mat->execute([':turma_id' => $turma_id, ':aluno_id' => $aluno_id]);
            if ((int) $stmt_mat->fetchColumn() === 0) {
                throw new Exception('Aluno não matriculado nesta turma');
            }

            $stmt->execute([':aula_id' => $aula_id, ':aluno_id' => $aluno_id]);
            $thread = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        // Thread, item e atualização da thread são gravados juntos (tudo ou nada)
        $pdo->beginTransaction();

        if (!$thread) {
            // criar thread
            $sql_ct = "INSERT INTO anotacoes_aula (aula_id, aluno_id, conteudo) VALUES (:aula_id, :aluno_id, '')";
            $stmt_ct = $pdo->prepare($sql_ct);
            $stmt_ct->execute([':aula_id' => $aula_id, ':aluno_id' => ($user_tipo === 'aluno' ? $user_id : $aluno_id)]);
            $thread_id = $pdo->lastInsertId();
        } else {
            $thread_id = $thread['id'];
        }

        $autor = ($user_tipo === 'aluno') ? 'aluno' : 'professor';
        $sql_insert = "INSERT INTO anotacoes_itens (anotacao_id, autor, conteudo) VALUES (:anotacao_id, :autor, :conteudo)";
        $stmt_i = $pdo->prepare($sql_insert);
        $stmt_i->execute([':anotacao_id' => $thread_id, ':autor' => $autor, ':conteudo' => $conteudo]);
        $item_id = $pdo->lastInsertId();

        // atualizar thread
        $sql_update_thread = "UPDATE anotacoes_aula SET visto = 0, data_visto = NULL, data_atualizacao = NOW() WHERE id = :id";
        $stmt_up = $pdo->prepare($sql_update_thread);
        $stmt_up->execute([':id' => $thread_id]);

        $pdo->commit();

        // Trecho da anotação para a notificação (mb_substr: não corta um caractere acentuado ao meio)
        $texto_puro = strip_tags($conteudo);
        $excerpt = mb_substr($texto_puro, 0, 100) . (mb_strlen($texto_puro) > 100 ? '...' : '');

        // A anotação já está salva: se a notificação falhar, só registra o erro.
        // (Antes o erro aparecia para o aluno e, ao tentar de novo, a anotação ficava duplicada.)
        try {
            // ===== CRIAR NOTIFICAÇÃO PARA O PROFESSOR =====
            if ($user_tipo === 'aluno') {
                $sql_notificacao = "INSERT INTO notificacoes 
                                    (usuario_id, tipo, titulo, mensagem, link, icone, cor, aula_id) 
                                    VALUES 
                                    (:professor_id, 'anotacao_aluno', :titulo, :mensagem, :link, 'fas fa-pen', '#28a745', :aula_id)";

                // Link direto para a página da aula do professor (ele abre detalhes_aula?aula_id=X)
                $link_notificacao = link_notificacao_aula('professor', (int) $aula_id, 'anotacoes');

                // Texto puro: o escape é feito só na exibição (antes aparecia "Let&#039;s talk")
                $titulo_notif = "Nova anotação de " . $user_nome;
                $mensagem_notif = "O aluno " . $user_nome . " adicionou uma anotação na aula \"" . 
                                  $titulo_aula . "\" (Turma: " . $nome_turma . ").\n\n" .
                                  "Trecho: \"" . $excerpt . "\"";

                $stmt_notif = $pdo->prepare($sql_notificacao);
                $stmt_notif->execute([
                    ':professor_id' => $professor_id,
                    ':titulo' => $titulo_notif,
                    ':mensagem' => $mensagem_notif,
                    ':link' => $link_notificacao,
                    ':aula_id' => $aula_id
                ]);
            }

            // Se for professor comentando, notificar o aluno
            if ($user_tipo === 'professor' && isset($aluno_id)) {
                $sql_notificacao = "INSERT INTO notificacoes 
                                    (usuario_id, tipo, titulo, mensagem, link, icone, cor, aula_id) 
                                    VALUES 
                                    (:aluno_id, 'comentario_professor', :titulo, :mensagem, :link, 'fas fa-chalkboard-teacher', '#007bff', :aula_id)";

                // Link direto para a página da aula do aluno (ele abre detalhes_aula?id=X)
                $link_notificacao = link_notificacao_aula('aluno', (int) $aula_id, 'anotacoes');

                $titulo_notif = "Professor respondeu sua anotação";
                $mensagem_notif = "O professor " . $user_nome . " respondeu à sua anotação na aula \"" . 
                                  $titulo_aula . "\".\n\n" .
                                  "Resposta: \"" . $excerpt . "\"";

                $stmt_notif = $pdo->prepare($sql_notificacao);
                $stmt_notif->execute([
                    ':aluno_id' => $aluno_id,
                    ':titulo' => $titulo_notif,
                    ':mensagem' => $mensagem_notif,
                    ':link' => $link_notificacao,
                    ':aula_id' => $aula_id
                ]);
            }
        } catch (Exception $e) {
            error_log('ajax_anotacoes_item: falha ao criar notificação da aula ' . $aula_id . ': ' . $e->getMessage());
        }

        // retornar dados do item
        $sql_sel = "SELECT id, autor, conteudo, data_criacao FROM anotacoes_itens WHERE id = :id";
        $stmt_sel = $pdo->prepare($sql_sel);
        $stmt_sel->execute([':id' => $item_id]);
        $item = $stmt_sel->fetch(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'item' => $item, 'thread_id' => $thread_id]);
        exit;
    }

    if ($acao === 'edit') {
        $item_id = $_POST['item_id'] ?? null;
        $conteudo = trim($_POST['conteudo'] ?? '');
        if (!$item_id || $conteudo === '') throw new Exception('Dados inválidos');

        $sql_sel = "SELECT ai.id, ai.autor, aa.aluno_id, aa.aula_id, a.professor_id
                    FROM anotacoes_itens ai
                    JOIN anotacoes_aula aa ON ai.anotacao_id = aa.id
                    JOIN aulas a ON aa.aula_id = a.id
                    WHERE ai.id = :id";
        $stmt = $pdo->prepare($sql_sel);
        $stmt->execute([':id' => $item_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new Exception('Item não encontrado');

        // permissões: só o autor do item, dono da thread (aluno) ou professor da aula pode editar
        if ($user_tipo === 'aluno' && ($row['autor'] !== 'aluno' || (int) $row['aluno_id'] !== (int) $user_id)) throw new Exception('Permissão negada');
        if ($user_tipo === 'professor' && ($row['autor'] !== 'professor' || (int) $row['professor_id'] !== (int) $user_id)) throw new Exception('Permissão negada');

        $sql_up = "UPDATE anotacoes_itens SET conteudo = :conteudo WHERE id = :id";
        $stmt_up = $pdo->prepare($sql_up);
        $stmt_up->execute([':conteudo' => $conteudo, ':id' => $item_id]);

        $sql_get = "SELECT id, autor, conteudo, data_criacao FROM anotacoes_itens WHERE id = :id";
        $stmt_get = $pdo->prepare($sql_get);
        $stmt_get->execute([':id' => $item_id]);
        $item = $stmt_get->fetch(PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'item' => $item]);
        exit;
    }

    if ($acao === 'delete') {
        $item_id = $_POST['item_id'] ?? null;
        if (!$item_id) throw new Exception('Dados inválidos');

        $sql_sel = "SELECT ai.id, ai.autor, aa.aluno_id, aa.aula_id, a.professor_id
                    FROM anotacoes_itens ai
                    JOIN anotacoes_aula aa ON ai.anotacao_id = aa.id
                    JOIN aulas a ON aa.aula_id = a.id
                    WHERE ai.id = :id";
        $stmt = $pdo->prepare($sql_sel);
        $stmt->execute([':id' => $item_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new Exception('Item não encontrado');

        // permissões: só o autor do item, dono da thread (aluno) ou professor da aula pode apagar
        if ($user_tipo === 'aluno' && ($row['autor'] !== 'aluno' || (int) $row['aluno_id'] !== (int) $user_id)) throw new Exception('Permissão negada');
        if ($user_tipo === 'professor' && ($row['autor'] !== 'professor' || (int) $row['professor_id'] !== (int) $user_id)) throw new Exception('Permissão negada');

        $sql_del = "DELETE FROM anotacoes_itens WHERE id = :id";
        $stmt_del = $pdo->prepare($sql_del);
        $stmt_del->execute([':id' => $item_id]);

        echo json_encode(['success' => true]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Ação inválida']);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>