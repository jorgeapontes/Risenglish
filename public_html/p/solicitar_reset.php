<?php
// Mesma configuração de cookie de sessão do resto do site
require_once __DIR__ . '/includes/sessao.php';
iniciar_sessao();

// Inclui os arquivos necessários
include_once 'includes/conexao.php';
include_once 'includes/email_config.php';
require_once 'includes/auditoria.php';

$msg_enviado = 'Se o e-mail estiver cadastrado, um link de redefinição foi enviado. Verifique sua caixa de entrada e spam.';

// Limites de pedidos (evita esgotar a cota de e-mails do SMTP):
// 1 pedido a cada 5 minutos por e-mail e no máximo 5 por hora por IP.
const RESET_INTERVALO_EMAIL_MIN = 5;
const RESET_MAX_POR_IP_HORA = 5;

/**
 * Registra o pedido e diz se ele pode seguir. Conta pedidos de e-mails cadastrados ou não,
 * para o limite não revelar quais existem. Em caso de erro (ex.: tabela ausente) deixa seguir.
 */
function reset_pedido_permitido(PDO $pdo, string $email, string $ip): bool
{
    try {
        $email_hash = hash('sha256', mb_strtolower($email)); // não guarda o e-mail em texto (LGPD)

        $stmt = $pdo->prepare("SELECT
                (SELECT COUNT(*) FROM reset_solicitacoes WHERE email_hash = :email AND data_hora > NOW() - INTERVAL " . RESET_INTERVALO_EMAIL_MIN . " MINUTE) AS por_email,
                (SELECT COUNT(*) FROM reset_solicitacoes WHERE ip = :ip AND data_hora > NOW() - INTERVAL 1 HOUR) AS por_ip");
        $stmt->execute([':email' => $email_hash, ':ip' => $ip]);
        $contagem = $stmt->fetch(PDO::FETCH_ASSOC);

        if ((int) $contagem['por_ip'] >= RESET_MAX_POR_IP_HORA) {
            error_log("solicitar_reset: limite de " . RESET_MAX_POR_IP_HORA . " pedidos por hora atingido para o IP {$ip}");
            return false;
        }

        $pdo->prepare("INSERT INTO reset_solicitacoes (email_hash, ip, data_hora) VALUES (:email, :ip, NOW())")
            ->execute([':email' => $email_hash, ':ip' => $ip]);

        return (int) $contagem['por_email'] === 0;
    } catch (PDOException $e) {
        error_log('solicitar_reset: falha ao verificar o limite de pedidos: ' . $e->getMessage());
        return true;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'])) {
    $email = trim($_POST['email']);
    $ip = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: '0.0.0.0';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $flash = ['tipo' => 'danger', 'texto' => 'E-mail inválido.'];
    } else {
        // A resposta é sempre a mesma (cadastrado ou não, enviado ou não, dentro ou fora do
        // limite), para a tela não revelar quais e-mails existem. Falhas vão para o log.
        $flash = ['tipo' => 'success', 'texto' => $msg_enviado];
        try {
            if (reset_pedido_permitido($pdo, $email, $ip)) {
                // 1. Verificar se o usuário existe
                $stmt = $pdo->prepare("SELECT id, nome FROM usuarios WHERE email = ?");
                $stmt->execute([$email]);
                $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($usuario) {
                    $usuario_id = $usuario['id'];
                    $usuario_nome = $usuario['nome'];

                    // 2. Gerar Token Único
                    $token = bin2hex(random_bytes(32));

                    // 3. Salvar Token no Banco
                    // A expiração é calculada pelo próprio MySQL para usar o mesmo relógio do NOW() em redefinir_senha.php
                    // (o PHP roda em America/Sao_Paulo e o MySQL de produção em UTC)
                    $stmt_update = $pdo->prepare("UPDATE usuarios SET reset_token = ?, token_expira_em = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?");
                    $stmt_update->execute([$token, $usuario_id]);
                    registrar_auditoria('reset_solicitado', "Pediu o link de 'esqueci a senha'", 'usuario', $usuario_id, (int) $usuario_id, auditoria_usuario((int) $usuario_id));

                    // 4. Montar Link de Redefinição
                    // Usa APP_URL do .env (url_base) para não depender do header Host, que pode ser forjado
                    $linkReset = url_base() . "/p/redefinir_senha?token={$token}";

                    // 5. Enviar E-mail
                    if (!enviarEmailReset($email, $usuario_nome, $linkReset)) {
                        error_log("solicitar_reset: falha ao enviar o e-mail de redefinição para o usuário {$usuario_id}");
                        registrar_auditoria('reset_email_falhou', 'Falha ao enviar o e-mail de redefinição de senha', 'usuario', $usuario_id, (int) $usuario_id, auditoria_usuario((int) $usuario_id));
                    }
                }
            }
        } catch (Exception $e) {
            error_log("Erro no processo de reset: " . $e->getMessage());
        }
    }

    // Post/Redirect/Get: guarda o feedback na sessão e redireciona,
    // assim recarregar a página não reenvia o formulário
    $_SESSION['flash_reset'] = $flash;
    header('Location: solicitar_reset', true, 303);
    exit;
}

// Lê e descarta o feedback (aparece só uma vez)
$flash = $_SESSION['flash_reset'] ?? null;
unset($_SESSION['flash_reset']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, follow">
    <title>Esqueci Minha Senha - Ris English</title>
    <link rel="stylesheet" href="../css/solicitar_reset.css?v=<?= @filemtime(__DIR__ . '/../css/solicitar_reset.css') ?>">
    <link rel="shortcut icon" href="../LogoRisenglish.png" type="image/x-icon">
    <?php require_once __DIR__ . '/includes/layout/marca_auth.php'; ?>
    <?= marca_auth_head() ?>
</head>
<body>
    <?php if ($flash): ?>
        <div class="toast toast-<?= $flash['tipo'] === 'success' ? 'success' : 'danger' ?>" id="toast"
             role="<?= $flash['tipo'] === 'success' ? 'status' : 'alert' ?>" aria-live="<?= $flash['tipo'] === 'success' ? 'polite' : 'assertive' ?>">
            <div class="toast-body">
                <span class="toast-icon" aria-hidden="true"><?= $flash['tipo'] === 'success' ? '&#10003;' : '&#10005;' ?></span>
                <span class="toast-text"><?= htmlspecialchars($flash['texto'], ENT_QUOTES, 'UTF-8') ?></span>
                <button type="button" class="toast-close" aria-label="Fechar" onclick="fecharToast()">&times;</button>
            </div>
            <div class="toast-progress"></div>
        </div>
    <?php endif; ?>

    <div class="login-container">
        <?= marca_auth('Esqueci minha senha') ?>

        <form method="POST" action="solicitar_reset">
            <p style="text-align: center; margin-bottom: 25px; color: #666;">Informe o email cadastrado para redefinir a senha.</p>
            <hr>

            <div class="form-group">
                <label for="email">E-mail</label>
                <input type="email" id="email" name="email" class="form-control" required>
            </div>

            <button type="submit" class="btn-primary">Solicitar Redefinição</button>
        </form>

        <a class="btn-home" href="../">&larr; Voltar para a Home</a>
    </div>

    <script>
        function fecharToast() {
            var toast = document.getElementById('toast');
            if (!toast || toast.classList.contains('toast-hide')) return;
            toast.classList.add('toast-hide');
            setTimeout(function () { toast.remove(); }, 300);
        }

        // Some sozinho depois de 5 segundos (mesma duração da barra de progresso no CSS)
        if (document.getElementById('toast')) {
            setTimeout(fecharToast, 5000);
        }
    </script>
<?php require __DIR__ . '/includes/layout/sem_reenvio.php'; ?>
</body>
</html>
