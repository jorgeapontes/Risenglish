<?php
// Define que o retorno será SEMPRE um JSON (evita que erros de PHP quebrem o JS)
header('Content-Type: application/json');
require_once '../includes/verifica_sessao.php';
require_once '../includes/conexao.php';

// Garante que apenas professor acessa esta página
if ($_SESSION['user_tipo'] !== 'professor') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

try {
    $dados = json_decode(file_get_contents('php://input'), true);

    if (!is_array($dados) || !isset($dados['id'], $dados['novaData'])) {
        echo json_encode(['status' => 'error', 'message' => 'Dados incompletos']);
        exit;
    }

    $id = filter_var($dados['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $professor_id = (int) $_SESSION['user_id'];

    // O FullCalendar envia 2025-12-20T10:00:00 (às vezes com fuso: -03:00) ou só 2025-12-20
    // quando a aula é solta na faixa de "dia inteiro". Sem hora, o horário atual é mantido.
    if ($id === false || !preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2})(?::(\d{2}))?)?/', (string) $dados['novaData'], $m)
        || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        echo json_encode(['status' => 'error', 'message' => 'Data inválida']);
        exit;
    }
    $data_aula = "{$m[1]}-{$m[2]}-{$m[3]}";
    $hora_limpa = null;
    if (isset($m[4]) && $m[4] !== '') {
        $segundos = isset($m[6]) && $m[6] !== '' ? $m[6] : '00';
        if ((int) $m[4] > 23 || (int) $m[5] > 59 || (int) $segundos > 59) {
            echo json_encode(['status' => 'error', 'message' => 'Horário inválido']);
            exit;
        }
        $hora_limpa = "{$m[4]}:{$m[5]}:{$segundos}";
    }

    // Só o professor dono da aula pode reagendá-la
    if (!professor_dono_da_aula($pdo, $id, $professor_id)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Esta aula não pertence a você.']);
        exit;
    }

    $sql = "UPDATE aulas SET data_aula = :data" . ($hora_limpa !== null ? ", horario = :hora" : "") . "
            WHERE id = :id AND professor_id = :professor_id";
    $params = [':data' => $data_aula, ':id' => $id, ':professor_id' => $professor_id];
    if ($hora_limpa !== null) {
        $params[':hora'] = $hora_limpa;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    // rowCount() = 0 aqui não é erro: a posse já foi conferida acima, então só significa
    // que a data/hora não mudou (aula solta no mesmo lugar).
    echo json_encode(['status' => 'success']);
} catch (Exception $e) {
    error_log('atualizar_aula: ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Erro ao atualizar banco']);
}
exit;
