<?php
require_once '../includes/verifica_sessao.php';
require_once '../includes/conexao.php';
require_once '../includes/auditoria.php';

// Garante que apenas admin acessa esta página
if ($_SESSION['user_tipo'] !== 'admin') {
    header("Location: ../login?erro=acesso_negado");
    exit;
}

$nome_usuario = $_SESSION['user_nome'];

if (!isset($pdo)) {
    die('<div class="alert alert-danger">Erro de Conexão: Variável PDO não definida.</div>');
}

// ===================================
// PROCESSAMENTO DE AÇÕES (CRUD)
// ===================================
$mensagem = '';
$tipo_mensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    try {
        if ($action === 'registrar_pagamento') {
            // AQUI O ID É DO PAGADOR (RESPONSÁVEL)
            $aluno_id = $_POST['aluno_id'] ?? null;
            $mes_referencia = $_POST['mes_referencia'] ?? null;
            $valor = $_POST['valor'] ?? 0;
            $data_pagamento = $_POST['data_pagamento'] ?? null;
            $observacoes = trim($_POST['observacoes'] ?? '');

            if (empty($aluno_id) || empty($mes_referencia) || empty($data_pagamento)) {
                throw new Exception("Dados obrigatórios faltando.");
            }

            // Verifica se já existe pagamento para este PAGADOR neste mês
            $stmt_check = $pdo->prepare("SELECT id FROM pagamentos WHERE aluno_id = ? AND mes_referencia = ?");
            $stmt_check->execute([$aluno_id, $mes_referencia . '-01']);
            
            if ($stmt_check->fetch()) {
                $stmt = $pdo->prepare("UPDATE pagamentos SET valor = ?, data_pagamento = ?, observacoes = ? WHERE aluno_id = ? AND mes_referencia = ?");
                $stmt->execute([$valor, $data_pagamento, $observacoes, $aluno_id, $mes_referencia . '-01']);
                $mensagem = "Pagamento atualizado com sucesso!";
            } else {
                $stmt = $pdo->prepare("INSERT INTO pagamentos (aluno_id, mes_referencia, valor, data_pagamento, observacoes) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$aluno_id, $mes_referencia . '-01', $valor, $data_pagamento, $observacoes]);
                $mensagem = "Pagamento registrado com sucesso!";
            }
            registrar_auditoria('pagamento_registrado', ($mensagem === 'Pagamento atualizado com sucesso!' ? 'Editou' : 'Registrou')
                . ' o pagamento de ' . date('m/Y', strtotime($mes_referencia . '-01')) . ' de ' . auditoria_usuario((int) $aluno_id)
                . ' — R$ ' . number_format((float) $valor, 2, ',', '.'), 'usuario', $aluno_id);
            
            $tipo_mensagem = 'success';

        } elseif ($action === 'atualizar_vencimento') {
            $aluno_id = $_POST['aluno_id'] ?? null;
            $dia_vencimento = $_POST['dia_vencimento'] ?? null;

            if (empty($aluno_id)) {
                throw new Exception("ID do usuário é obrigatório.");
            }

            $stmt = $pdo->prepare("UPDATE usuarios SET dia_vencimento = ? WHERE id = ?");
            $stmt->execute([$dia_vencimento ?: null, $aluno_id]);
            registrar_auditoria('vencimento_alterado', 'Mudou o dia de vencimento de ' . auditoria_usuario((int) $aluno_id) . ' para ' . ($dia_vencimento ?: 'nenhum'), 'usuario', $aluno_id);
            
            $mensagem = "Data de vencimento atualizada com sucesso!";
            $tipo_mensagem = 'success';

        } elseif ($action === 'remover_pagamento') {
            $pagamento_id = $_POST['pagamento_id'] ?? null;
            
            if (empty($pagamento_id)) {
                throw new Exception("ID do pagamento é obrigatório.");
            }

            $stmt = $pdo->prepare("SELECT aluno_id, mes_referencia, valor FROM pagamentos WHERE id = ?");
            $stmt->execute([$pagamento_id]);
            $pagamento = $stmt->fetch(PDO::FETCH_ASSOC);

            $stmt = $pdo->prepare("DELETE FROM pagamentos WHERE id = ?");
            $stmt->execute([$pagamento_id]);
            if ($pagamento) {
                registrar_auditoria('pagamento_excluido', 'Excluiu o pagamento de ' . date('m/Y', strtotime($pagamento['mes_referencia']))
                    . ' de ' . auditoria_usuario((int) $pagamento['aluno_id']) . ' — R$ ' . number_format((float) $pagamento['valor'], 2, ',', '.'), 'pagamento', $pagamento_id);
            }
            
            $mensagem = "Pagamento removido com sucesso!";
            $tipo_mensagem = 'success';
        } elseif ($action === 'reativar_usuario') {
            $usuario_id = $_POST['usuario_id'] ?? null;
            
            if (empty($usuario_id)) {
                throw new Exception("ID do usuário é obrigatório.");
            }

            $stmt = $pdo->prepare("UPDATE usuarios SET status = 'ativo' WHERE id = ? AND tipo_usuario <> 'master'");
            $stmt->execute([$usuario_id]);
            registrar_auditoria('usuario_status', 'Reativou o usuário ' . auditoria_usuario((int) $usuario_id) . ' pela tela de pagamentos', 'usuario', $usuario_id);
            
            $mensagem = "Usuário reativado com sucesso!";
            $tipo_mensagem = 'success';
        }

    } catch (Exception $e) {
        $mensagem = "Erro: " . $e->getMessage();
        $tipo_mensagem = 'danger';
    }
}

// ===================================
// BUSCAR DADOS (AGRUPADOS POR RESPONSÁVEL)
// ===================================

$filtro_mes = $_GET['filtro_mes'] ?? date('Y-m');
$filtro_busca = $_GET['filtro_busca'] ?? '';
$filtro_status = $_GET['filtro_status'] ?? 'todos'; // Novo filtro de status
$mes_referencia_inicio = $filtro_mes . '-01';

// Determinar se o mês filtrado é passado, atual ou futuro
$data_filtro = new DateTime($filtro_mes . '-01');
$data_atual = new DateTime(date('Y-m-01'));
$mes_ano_filtro = $data_filtro->format('Y-m');
$mes_ano_atual = $data_atual->format('Y-m');

$alunos_pagamentos = [];
try {
    // Query ajustada para respeitar o filtro de status em TODOS os meses
    $sql = "
        SELECT DISTINCT
            pagador.id,
            pagador.nome,
            pagador.email,
            pagador.dia_vencimento,
            pagador.status,
            p.id as pagamento_id,
            p.valor,
            p.data_pagamento,
            p.observacoes,
            p.mes_referencia,
            -- Subquery para pegar nomes dos dependentes (somente dependentes pagantes e ativos)
            (SELECT GROUP_CONCAT(u_dep.nome SEPARATOR ', ') 
             FROM usuarios u_dep 
             WHERE u_dep.responsavel_financeiro_id = pagador.id
                 AND IFNULL(u_dep.nao_pagante,0) = 0
                 AND u_dep.status != 'desativado') as dependentes_ativos,
            -- Subquery para pegar nomes dos dependentes inativos (para informação)
            (SELECT GROUP_CONCAT(u_dep.nome SEPARATOR ', ') 
             FROM usuarios u_dep 
             WHERE u_dep.responsavel_financeiro_id = pagador.id
                 AND IFNULL(u_dep.nao_pagante,0) = 0
                 AND u_dep.status = 'desativado') as dependentes_inativos
        FROM usuarios pagador
        LEFT JOIN pagamentos p ON pagador.id = p.aluno_id AND p.mes_referencia = ?
        LEFT JOIN usuarios dep ON dep.responsavel_financeiro_id = pagador.id 
            AND IFNULL(dep.nao_pagante,0) = 0 
            AND dep.status != 'desativado'
        WHERE 
            -- Excluir usuários marcados como não pagantes
            IFNULL(pagador.nao_pagante,0) = 0
    ";
    
    $params = [$mes_referencia_inicio];
    
    // Aplicar filtro de status baseado na seleção do usuário
    if ($filtro_status === 'ativos') {
        $sql .= " AND pagador.status != 'desativado'";
    } elseif ($filtro_status === 'inativos') {
        $sql .= " AND pagador.status = 'desativado'";
    }
    // Se for 'todos', não adiciona filtro - mostra todos independente do status
    
    // Condição para identificar pagadores válidos
    $sql .= " AND (
                -- Ou é um aluno independente (sem resp)
                (pagador.tipo_usuario = 'aluno' AND pagador.responsavel_financeiro_id IS NULL)
                OR
                -- Ou é responsável por alguém (com dependentes pagantes)
                (dep.id IS NOT NULL)
                OR
                -- OU tem pagamento registrado neste mês (para casos de alunos com histórico)
                p.id IS NOT NULL
            )
    ";
    
    if (!empty($filtro_busca)) {
        $sql .= " AND (pagador.nome LIKE ? OR pagador.email LIKE ?)";
        $busca_param = '%' . $filtro_busca . '%';
        $params[] = $busca_param;
        $params[] = $busca_param;
    }
    
    $sql .= " GROUP BY pagador.id ORDER BY pagador.nome";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $alunos_pagamentos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    $mensagem = "Erro ao carregar dados: " . $e->getMessage();
    $tipo_mensagem = 'danger';
}

// Calcular estatísticas e status
$total_mes = 0;
$total_pago = 0;
$total_pendente = 0;
$total_atrasado = 0;
$count_pagos = 0;
$count_pendentes = 0;
$count_atrasados = 0;
$count_inativos = 0;

$hoje = new DateTime();
foreach ($alunos_pagamentos as &$aluno) {
    // Verificar se está inativo
    if ($aluno['status'] === 'desativado') {
        $count_inativos++;
    }
    
    if (!empty($aluno['data_pagamento'])) {
        $aluno['status_pagamento'] = 'pago';
        $total_pago += (float)$aluno['valor'];
        $total_mes += (float)$aluno['valor'];
        $count_pagos++;
    } else {
        if (!empty($aluno['dia_vencimento']) && $aluno['status'] !== 'desativado') {
            try {
                $data_vencimento = new DateTime($filtro_mes . '-' . str_pad($aluno['dia_vencimento'], 2, '0', STR_PAD_LEFT));
                
                if ($hoje > $data_vencimento) {
                    $aluno['status_pagamento'] = 'atrasado';
                    $count_atrasados++;
                } else {
                    $aluno['status_pagamento'] = 'pendente';
                    $count_pendentes++;
                }
            } catch (Exception $e) {
                $aluno['status_pagamento'] = 'pendente';
                $count_pendentes++;
            }
        } else {
            $aluno['status_pagamento'] = 'pendente';
            if ($aluno['status'] !== 'desativado') {
                $count_pendentes++;
            }
        }
    }
}
unset($aluno);

// Calcular totais adicionais para o alerta
$total_registros = count($alunos_pagamentos);
$total_ativos = $total_registros - $count_inativos;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciar Pagamentos - Admin Risenglish</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha384-nRgPTkuX86pH8yjPJUAFuASXQSSl2/bBUiNV47vSYpKFxHJhbcrGnmlYpYJMeD7a" crossorigin="anonymous">
    <link rel="shortcut icon" href="../../LogoRisenglish.png" type="image/x-icon">
    <link rel="stylesheet" href="../../css/admin/base.css?v=<?= @filemtime(__DIR__ . '/../../css/admin/base.css') ?>">
    <link rel="stylesheet" href="../../css/admin/pagamentos.css?v=<?= @filemtime(__DIR__ . '/../../css/admin/pagamentos.css') ?>">
</head>
<body>

<div class="d-flex">
    <?php $paginaAtiva = 'pagamentos'; require '../includes/layout/admin_sidebar.php'; ?>

    <div class="main-content flex-grow-1">
        <h1 class="mb-4">Controle de Pagamentos - PIX</h1>
        
        <?php if ($mensagem): ?>
            <div class="alert alert-<?= $tipo_mensagem ?> alert-dismissible fade show" role="alert">
                <?= $mensagem ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="stats-cards">
            <div class="stat-card pago">
                <h6><i class="fas fa-check-circle"></i> Pagos</h6>
                <div class="value">R$ <?= number_format($total_pago, 2, ',', '.') ?></div>
                <div class="count"><?= $count_pagos ?> pagante(s)</div>
            </div>
            <div class="stat-card pendente">
                <h6><i class="fas fa-clock"></i> Pendentes</h6>
                <div class="value"><?= $count_pendentes ?></div>
                <div class="count">pagante(s)</div>
            </div>
            <div class="stat-card atrasado">
                <h6><i class="fas fa-exclamation-triangle"></i> Atrasados</h6>
                <div class="value"><?= $count_atrasados ?></div>
                <div class="count">pagante(s)</div>
            </div>
            <div class="stat-card total">
                <h6><i class="fas fa-calendar-alt"></i> Total do Mês</h6>
                <div class="value">R$ <?= number_format($total_mes, 2, ',', '.') ?></div>
            </div>
        </div>

        <div class="filter-section">
            <form method="GET" class="d-flex gap-3 w-100 align-items-end">
                <div style="flex: 1;">
                    <label class="form-label mb-1">
                        <i class="fas fa-search"></i> Buscar Pagador
                    </label>
                    <input type="text" 
                           name="filtro_busca" 
                           class="form-control" 
                           placeholder="Digite o nome ou email do responsável..."
                           value="<?= htmlspecialchars($filtro_busca) ?>">
                </div>
                <div style="flex: 0 0 200px;">
                    <label class="form-label mb-1">
                        <i class="fas fa-calendar-alt"></i> Mês de Referência
                    </label>
                    <input type="month" 
                           name="filtro_mes" 
                           class="form-control" 
                           value="<?= htmlspecialchars($filtro_mes) ?>">
                </div>
                <div style="flex: 0 0 180px;">
                    <label class="form-label mb-1">
                        <i class="fas fa-filter"></i> Status
                    </label>
                    <select name="filtro_status" class="form-select">
                        <option value="todos" <?= $filtro_status === 'todos' ? 'selected' : '' ?>>Todos</option>
                        <option value="ativos" <?= $filtro_status === 'ativos' ? 'selected' : '' ?>>Ativos</option>
                        <option value="inativos" <?= $filtro_status === 'inativos' ? 'selected' : '' ?>>Inativos</option>
                    </select>
                </div>
                <div style="flex: 0 0 auto;">
                    <button type="submit" class="btn btn-registrar">
                        <i class="fas fa-filter"></i> Filtrar
                    </button>
                </div>
                <?php if (!empty($filtro_busca) || $filtro_status !== 'todos'): ?>
                <div style="flex: 0 0 auto;">
                    <a href="pagamentos" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Limpar
                    </a>
                </div>
                <?php endif; ?>
            </form>
        </div>

        <?php if (!empty($filtro_busca)): ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i> 
            Mostrando resultados para: <strong>"<?= htmlspecialchars($filtro_busca) ?>"</strong>
            <?php if (empty($alunos_pagamentos)): ?>
                - Nenhum responsável encontrado.
            <?php else: ?>
                - <?= count($alunos_pagamentos) ?> encontrado(s) (<?= $total_ativos ?> ativos, <?= $count_inativos ?> inativos).
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($filtro_status === 'inativos' && $count_inativos === 0): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle"></i> 
            Nenhum aluno inativo encontrado para o mês <?= date('m/Y', strtotime($filtro_mes)) ?>.
        </div>
        <?php endif; ?>

        <?php if ($filtro_status === 'ativos' && $total_ativos === 0): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle"></i> 
            Nenhum aluno ativo encontrado para o mês <?= date('m/Y', strtotime($filtro_mes)) ?>.
        </div>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table table-striped align-middle tabela-cartoes">
                <thead>
                    <tr>
                        <th>Responsável Financeiro</th>
                        <th>Vencimento</th>
                        <th>Status Pagamento</th>
                        <th>Data Pagamento</th>
                        <th>Valor Pago</th>
                        <th>Observações</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($alunos_pagamentos)): ?>
                        <tr><td colspan="7" class="text-center">Nenhum registro encontrado para este mês.</td></tr>
                    <?php else: ?>
                        <?php foreach ($alunos_pagamentos as $aluno): ?>
                        <tr class="<?= $aluno['status'] === 'desativado' ? 'table-secondary' : '' ?>">
                            <td>
                                <div class="d-flex align-items-center">
                                    <strong><?= htmlspecialchars($aluno['nome']) ?></strong>
                                    <?php if ($aluno['status'] === 'desativado'): ?>
                                        <span class="badge-status inativo">Inativo</span>
                                    <?php else: ?>
                                        <span class="badge-status ativo">Ativo</span>
                                    <?php endif; ?>
                                </div>
                                <small class="text-muted"><?= htmlspecialchars($aluno['email']) ?></small>
                                
                                <?php if (!empty($aluno['dependentes_ativos'])): ?>
                                    <div class="dependente-info ativos">
                                        <i class="fas fa-users"></i> Dependentes ativos: <?= htmlspecialchars($aluno['dependentes_ativos']) ?>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($aluno['dependentes_inativos'])): ?>
                                    <div class="dependente-info inativos">
                                        <i class="fas fa-user-slash"></i> Dependentes inativos: <?= htmlspecialchars($aluno['dependentes_inativos']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($aluno['dia_vencimento']): ?>
                                    <span class="badge vencimento-badge bg-info">
                                        Dia <?= $aluno['dia_vencimento'] ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted">Não definido</span>
                                <?php endif; ?>
                                
                                <?php if ($aluno['status'] !== 'desativado'): ?>
                                    <button class="btn btn-vencimento btn-sm ms-1" 
                                            onclick="editarVencimento(<?= $aluno['id'] ?>, <?= htmlspecialchars(json_encode($aluno['nome']), ENT_QUOTES) ?>, <?= $aluno['dia_vencimento'] ?? 'null' ?>)">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($aluno['status_pagamento']): ?>
                                    <span class="badge badge-<?= $aluno['status_pagamento'] ?>">
                                        <?php 
                                            $status_texto = [
                                                'pago' => 'Pago',
                                                'pendente' => 'Pendente',
                                                'atrasado' => 'Atrasado'
                                            ];
                                            echo $status_texto[$aluno['status_pagamento']];
                                        ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($aluno['data_pagamento']): ?>
                                    <?= (new DateTime($aluno['data_pagamento']))->format('d/m/Y') ?>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($aluno['valor']): ?>
                                    <strong>R$ <?= number_format($aluno['valor'], 2, ',', '.') ?></strong>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($aluno['observacoes']): ?>
                                    <div style="max-width: 200px; white-space: normal;">
                                        <small><?= htmlspecialchars($aluno['observacoes']) ?></small>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($aluno['status'] !== 'desativado'): ?>
                                    <button class="btn btn-registrar btn-sm"<?= $aluno['data_pagamento'] ? ' title="Editar pagamento" aria-label="Editar pagamento"' : '' ?> 
                                            onclick='registrarPagamento(<?= json_encode([
                                                "aluno_id" => $aluno["id"],
                                                "aluno_nome" => $aluno["nome"],
                                                "mes_referencia" => $filtro_mes,
                                                "pagamento_id" => $aluno["pagamento_id"],
                                                "valor" => $aluno["valor"],
                                                "data_pagamento" => $aluno["data_pagamento"],
                                                "observacoes" => $aluno["observacoes"]
                                            ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                                        <i class="fas fa-<?= $aluno['data_pagamento'] ? 'edit' : 'plus' ?>"></i>
                                        <?= $aluno['data_pagamento'] ? '' : 'Registrar' ?>
                                    </button>
                                <?php endif; ?>
                                
                                <?php if ($aluno['pagamento_id']): ?>
                                    <button class="btn btn-remover btn-sm ms-1" 
                                            onclick="removerPagamento(<?= $aluno['pagamento_id'] ?>, <?= htmlspecialchars(json_encode($aluno['nome']), ENT_QUOTES) ?>)">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                <?php endif; ?>
                                
                                <?php if ($aluno['status'] === 'desativado'): ?>
                                    <button class="btn-reativar btn-sm ms-1" 
                                            onclick="reativarUsuario(<?= $aluno['id'] ?>, <?= htmlspecialchars(json_encode($aluno['nome']), ENT_QUOTES) ?>)">
                                        <i class="fas fa-user-check"></i> Reativar
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalRegistrarPagamento" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalPagamentoLabel">Registrar Pagamento</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="pagamentos">
                <div class="modal-body">
                    <input type="hidden" name="action" value="registrar_pagamento">
                    <input type="hidden" name="aluno_id" id="pagamento_aluno_id">
                    <input type="hidden" name="mes_referencia" id="pagamento_mes_referencia">
                    
                    <div class="mb-3">
                        <label class="form-label">Responsável Financeiro</label>
                        <input type="text" class="form-control" id="pagamento_aluno_nome" readonly>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Mês de Referência</label>
                        <input type="text" class="form-control" id="pagamento_mes_display" readonly>
                    </div>
                    
                    <div class="mb-3">
                        <label for="valor" class="form-label">Valor Pago (R$) *</label>
                        <input type="number" step="0.01" class="form-control" id="pagamento_valor" name="valor" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="data_pagamento" class="form-label">Data do Pagamento *</label>
                        <input type="date" class="form-control" id="pagamento_data" name="data_pagamento" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="observacoes" class="form-label">Observações</label>
                        <textarea class="form-control" id="pagamento_observacoes" name="observacoes" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-registrar">Salvar Pagamento</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="modalEditarVencimento" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalVencimentoLabel">Definir Vencimento</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="pagamentos">
                <div class="modal-body">
                    <input type="hidden" name="action" value="atualizar_vencimento">
                    <input type="hidden" name="aluno_id" id="vencimento_aluno_id">
                    
                    <div class="mb-3">
                        <label class="form-label">Responsável</label>
                        <input type="text" class="form-control" id="vencimento_aluno_nome" readonly>
                    </div>
                    
                    <div class="mb-3">
                        <label for="dia_vencimento" class="form-label">Dia do Vencimento *</label>
                        <select class="form-select" name="dia_vencimento" id="vencimento_dia" required>
                            <option value="">Selecione o dia</option>
                            <?php for($i = 1; $i <= 31; $i++): ?>
                                <option value="<?= $i ?>">Dia <?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                        <small class="text-muted">Dia do mês em que o pagamento vence</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-vencimento">Salvar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<form id="formRemover" method="POST" action="pagamentos">
    <input type="hidden" name="action" value="remover_pagamento">
    <input type="hidden" name="pagamento_id" id="remover_pagamento_id">
</form>

<form id="formReativar" method="POST" action="pagamentos">
    <input type="hidden" name="action" value="reativar_usuario">
    <input type="hidden" name="usuario_id" id="reativar_usuario_id">
</form>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<script>
    function registrarPagamento(dados) {
        document.getElementById('pagamento_aluno_id').value = dados.aluno_id;
        document.getElementById('pagamento_aluno_nome').value = dados.aluno_nome;
        document.getElementById('pagamento_mes_referencia').value = dados.mes_referencia;
        
        // Formatar mês para exibição
        const [ano, mes] = dados.mes_referencia.split('-');
        const meses = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 
                       'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
        document.getElementById('pagamento_mes_display').value = meses[parseInt(mes) - 1] + '/' + ano;
        
        // Preencher dados se já existir pagamento
        document.getElementById('pagamento_valor').value = dados.valor || '';
        document.getElementById('pagamento_data').value = dados.data_pagamento || '';
        document.getElementById('pagamento_observacoes').value = dados.observacoes || '';
        
        // Mudar título do modal
        if (dados.pagamento_id) {
            document.getElementById('modalPagamentoLabel').innerText = 'Editar Pagamento - ' + dados.aluno_nome;
        } else {
            document.getElementById('modalPagamentoLabel').innerText = 'Registrar Pagamento - ' + dados.aluno_nome;
        }
        
        var myModal = new bootstrap.Modal(document.getElementById('modalRegistrarPagamento'));
        myModal.show();
    }

    function editarVencimento(aluno_id, aluno_nome, dia_atual) {
        document.getElementById('vencimento_aluno_id').value = aluno_id;
        document.getElementById('vencimento_aluno_nome').value = aluno_nome;
        document.getElementById('vencimento_dia').value = dia_atual || '';
        
        var myModal = new bootstrap.Modal(document.getElementById('modalEditarVencimento'));
        myModal.show();
    }
    
    function removerPagamento(pagamento_id, aluno_nome) {
        if (confirm(`Tem certeza que deseja remover o pagamento de ${aluno_nome}? Esta ação é irreversível.`)) {
            document.getElementById('remover_pagamento_id').value = pagamento_id;
            document.getElementById('formRemover').submit();
        }
    }
    
    function reativarUsuario(usuario_id, aluno_nome) {
        if (confirm(`Deseja reativar o usuário ${aluno_nome}? Ele voltará a aparecer nos meses atuais/futuros.`)) {
            document.getElementById('reativar_usuario_id').value = usuario_id;
            document.getElementById('formReativar').submit();
        }
    }
</script>
</body>
</html>