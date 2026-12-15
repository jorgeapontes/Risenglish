<?php
require_once '../includes/verifica_sessao.php';
require_once '../includes/conexao.php';
require_once '../includes/auditoria.php';
require_once '../includes/site_settings.php';

// Garante que apenas admin acessa esta página
if ($_SESSION['user_tipo'] !== 'admin') {
    header("Location: ../login?erro=acesso_negado");
    exit;
}

$uploadDir = __DIR__ . '/../../uploads/site/';
if(!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

$messages = [];
if($_SERVER['REQUEST_METHOD'] === 'POST'){
    // Texto e links
    $fields = [
        'hero_title_line1','hero_title_line2','hero_subtitle',
        'hero_button1_text','hero_button1_link','hero_button2_text','hero_button2_link',
        'methodology_title','methodology_text1','methodology_text2',
        'about_text','contact_form_link','contact_whatsapp_link','contact_instagram','footer_tagline'
    ];

    foreach($fields as $f){
        $val = isset($_POST[$f]) ? trim($_POST[$f]) : '';
        set_setting($f, $val);
    }

    // Upload de imagens (logo, hero, methodology, about)
    $imageFields = [
        'logo_image' => 'LogoRisenglish.png',
        'hero_image' => 'LogoRisenglish.png',
        'methodology_image' => 'Metodologia.png',
        'about_image' => 'php/professora.jpg'
    ];

    foreach($imageFields as $inputName => $default){
        if(isset($_FILES[$inputName]) && $_FILES[$inputName]['error'] === UPLOAD_ERR_OK){
            $tmp = $_FILES[$inputName]['tmp_name'];
            $orig = basename($_FILES[$inputName]['name']);
            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
            $allowed = ['png','jpg','jpeg','gif','webp','svg'];
            if(!in_array($ext, $allowed)){
                $messages[] = "Formato não suportado para $inputName";
                continue;
            }

            // Valida o tipo real do arquivo (não confia só na extensão)
            $mimesPermitidos = [
                'png' => ['image/png'],
                'jpg' => ['image/jpeg'],
                'jpeg' => ['image/jpeg'],
                'gif' => ['image/gif'],
                'webp' => ['image/webp'],
                'svg' => ['image/svg+xml', 'text/xml', 'text/plain', 'text/html'],
            ];
            $finfoImg = finfo_open(FILEINFO_MIME_TYPE);
            $mimeReal = finfo_file($finfoImg, $tmp);
            finfo_close($finfoImg);
            if (!in_array($mimeReal, $mimesPermitidos[$ext], true)) {
                $messages[] = "Arquivo inválido para $inputName";
                continue;
            }

            // SVG é texto/XML: bloqueia conteúdo com script embutido (risco de XSS armazenado)
            if ($ext === 'svg') {
                $conteudoSvg = file_get_contents($tmp);
                if (preg_match('/<\s*script|on\w+\s*=|javascript:/i', $conteudoSvg)) {
                    $messages[] = "Arquivo SVG rejeitado por conter conteúdo potencialmente malicioso ($inputName)";
                    continue;
                }
            }

            $name = uniqid('site_') . '.' . $ext;
            $dest = $uploadDir . $name;
            if(move_uploaded_file($tmp, $dest)){
                // armazena caminho relativo a partir da raiz do projeto
                $rel = 'uploads/site/' . $name;
                set_setting($inputName, $rel);
            } else {
                $messages[] = "Falha ao enviar $inputName";
            }
        }
    }

    $messages[] = 'Configurações salvas.';
    registrar_auditoria('site_personalizado', 'Salvou as alterações da página inicial (Personalizar Site)', 'site');
}

function val($k, $d=''){
    return htmlspecialchars(get_setting($k, $d));
}

?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Personalizar Página Inicial - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha384-nRgPTkuX86pH8yjPJUAFuASXQSSl2/bBUiNV47vSYpKFxHJhbcrGnmlYpYJMeD7a" crossorigin="anonymous">
    <link rel="shortcut icon" href="../../LogoRisenglish.png" type="image/x-icon">
    <link rel="stylesheet" href="../../css/admin/base.css?v=<?= @filemtime(__DIR__ . '/../../css/admin/base.css') ?>">
    <link rel="stylesheet" href="../../css/admin/personalizar_index.css?v=<?= @filemtime(__DIR__ . '/../../css/admin/personalizar_index.css') ?>">
</head>
<body>

<div class="d-flex">
    <?php $paginaAtiva = 'personalizar'; require '../includes/layout/admin_sidebar.php'; ?>

    <div class="main-content flex-grow-1">
        <h1 class="mb-4">Personalizar Página Inicial</h1>
        <?php foreach($messages as $m): ?>
            <div class="alert alert-info"><?= $m ?></div>
        <?php endforeach; ?>

        <form method="post" enctype="multipart/form-data">
        <div class="mb-3">
            <label class="form-label">Hero - Título Linha 1</label>
            <input class="form-control" name="hero_title_line1" value="<?= val('hero_title_line1','Fale inglês com confiança.') ?>">
        </div>
        <div class="mb-3">
            <label class="form-label">Hero - Título Linha 2</label>
            <input class="form-control" name="hero_title_line2" value="<?= val('hero_title_line2','Cresça com propósito.') ?>">
        </div>
        <div class="mb-3">
            <label class="form-label">Hero - Subtítulo</label>
            <textarea class="form-control" name="hero_subtitle"><?= val('hero_subtitle','Desbloqueie seu potencial...') ?></textarea>
        </div>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label class="form-label">Botão 1 - Texto</label>
                <input class="form-control" name="hero_button1_text" value="<?= val('hero_button1_text','Conheça o Método') ?>">
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Botão 1 - Link</label>
                <input class="form-control" name="hero_button1_link" value="<?= val('hero_button1_link','#methodology') ?>">
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Botão 2 - Texto</label>
                <input class="form-control" name="hero_button2_text" value="<?= val('hero_button2_text','Quero me Inscrever!') ?>">
            </div>
            <div class="col-md-6 mb-3">
                <label class="form-label">Botão 2 - Link</label>
                <input class="form-control" name="hero_button2_link" value="<?= val('hero_button2_link','#contact') ?>">
            </div>
        </div>
        
        <hr>
        <h4>Logo / Hero</h4>
        <div class="mb-3">
            <label class="form-label">Logo (opcional)</label>
            <input type="file" name="logo_image" class="form-control">
            <img src="/<?= htmlspecialchars(get_setting('logo_image','LogoRisenglish.png')) ?>" alt="" style="max-width:120px;margin-top:8px">
        </div>
        <div class="mb-3">
            <label class="form-label">Hero Image (opcional)</label>
            <input type="file" name="hero_image" class="form-control">
            <img src="/<?= htmlspecialchars(get_setting('hero_image','LogoRisenglish.png')) ?>" alt="" style="max-width:200px;margin-top:8px">
        </div>

        <hr>
        <h4>Metodologia</h4>
        <div class="mb-3">
            <label class="form-label">Título</label>
            <input class="form-control" name="methodology_title" value="<?= val('methodology_title','Nossa Metodologia') ?>">
        </div>
        <div class="mb-3">
            <label class="form-label">Texto 1</label>
            <textarea class="form-control" name="methodology_text1"><?= val('methodology_text1','Você nasceu biologicamente programado...') ?></textarea>
        </div>
        <div class="mb-3">
            <label class="form-label">Texto 2</label>
            <textarea class="form-control" name="methodology_text2"><?= val('methodology_text2','É porque o cérebro...') ?></textarea>
        </div>
        <div class="mb-3">
            <label class="form-label">Imagem da Metodologia (opcional)</label>
            <input type="file" name="methodology_image" class="form-control">
            <img src="/<?= htmlspecialchars(get_setting('methodology_image','Metodologia.png')) ?>" alt="" style="max-width:200px;margin-top:8px">
        </div>

        <hr>
        <h4>Sobre</h4>
        <div class="mb-3">
            <label class="form-label">Texto Sobre</label>
            <textarea class="form-control" name="about_text"><?= val('about_text') ?></textarea>
        </div>
        <div class="mb-3">
            <label class="form-label">Imagem Sobre (opcional)</label>
            <input type="file" name="about_image" class="form-control">
            <img src="/<?= htmlspecialchars(get_setting('about_image','p/professora.jpg')) ?>" alt="" style="max-width:200px;margin-top:8px">
        </div>

        <hr>
        <h4>Contato & Footer</h4>
        <div class="mb-3">
            <label class="form-label">Link do Formulário</label>
            <input class="form-control" name="contact_form_link" value="<?= val('contact_form_link','https://docs.google.com/forms/d/e/1FAIpQLSdEDqEX0jYnXMELzBEpa1H-QYoOAyxAFCc_xsPAXOK_PzTPeg/viewform') ?>">
        </div>
        <div class="mb-3">
            <label class="form-label">Link WhatsApp</label>
            <input class="form-control" name="contact_whatsapp_link" value="<?= val('contact_whatsapp_link','https://wa.me/554197162705?text=Olá! Gostaria de mais informações sobre as aulas') ?>">
        </div>
        <div class="mb-3">
            <label class="form-label">Link Instagram</label>
            <input class="form-control" name="contact_instagram" value="<?= val('contact_instagram','https://www.instagram.com/miss.antero/') ?>">
        </div>
        <div class="mb-3">
            <label class="form-label">Footer - Tagline</label>
            <input class="form-control" name="footer_tagline" value="<?= val('footer_tagline','Transformando vidas através do inglês com metodologia natural e humana.') ?>">
        </div>


        <button class="btn btn-primary">Salvar</button>
        <a href="dashboard" class="btn btn-secondary">Cancelar</a>
    </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
</body>
</html>
