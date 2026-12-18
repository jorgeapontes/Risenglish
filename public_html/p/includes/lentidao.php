<?php
/**
 * Registro de páginas lentas: toda requisição do site que passa de LENTIDAO_LIMITE_MS vira
 * uma linha em PASTA_PRIVADA/logs/paginas_lentas.log (uma linha JSON por vez).
 * O master vê o resumo na seção "Lentidão" do monitoramento; a manutenção diária
 * (limpar_logs.php) apaga o que tem mais de LENTIDAO_DIAS dias.
 *
 * O tempo vai do início da requisição ($_SERVER['REQUEST_TIME_FLOAT'], marcado pelo PHP
 * antes de qualquer código) até o fim do script: carregado por includes/conexao.php,
 * vale para todas as páginas sem mexer nelas.
 */

const LENTIDAO_LIMITE_MS = 1000;
const LENTIDAO_DIAS = 30;
const LENTIDAO_MAX_BYTES = 2 * 1024 * 1024;
// Lentas por natureza (entregam arquivos grandes, como PDFs e backups): não entram
const LENTIDAO_IGNORAR = [
    'master/baixar_backup.php',
    'admin/baixar_anexo.php',
    'aluno/download.php',
    'visualizar_conteudo.php',
];

function lentidao_arquivo(): string
{
    return PASTA_PRIVADA . '/logs/paginas_lentas.log';
}

/** Endereço sem valores sensíveis (token, senha...), para ajudar a repetir o caso. */
function lentidao_url(string $url): string
{
    $url = mb_substr($url, 0, 300);
    return preg_replace('/([?&](?:token|csrf|senha|password|pass|key|code|secret)[^=&]*=)[^&#]*/i', '$1***', $url);
}

function lentidao_iniciar(): void
{
    if (PHP_SAPI === 'cli' || defined('LENTIDAO_ATIVO') || !defined('PASTA_PRIVADA') || !is_dir(PASTA_PRIVADA . '/logs')) {
        return;
    }
    define('LENTIDAO_ATIVO', true);
    register_shutdown_function('lentidao_registrar');
}

function lentidao_registrar(): void
{
    $inicio = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? 0);
    if ($inicio <= 0) {
        return;
    }
    $ms = (int) round((microtime(true) - $inicio) * 1000);
    if ($ms < LENTIDAO_LIMITE_MS) {
        return;
    }
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    foreach (LENTIDAO_IGNORAR as $ignorar) {
        if (substr($script, -strlen('/' . $ignorar)) === '/' . $ignorar) {
            return;
        }
    }
    $url = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $registro = [
        't'      => time(),
        'ms'     => $ms,
        'pagina' => mb_substr(strtok($url, '?') ?: '/', 0, 200),
        'url'    => lentidao_url($url),
        'metodo' => (string) ($_SERVER['REQUEST_METHOD'] ?? '?'),
        'status' => (int) http_response_code(),
        'mb'     => round(memory_get_peak_usage(true) / 1048576, 1),
        'quem'   => isset($_SESSION['user_tipo']) ? (string) $_SESSION['user_tipo'] : 'visitante',
    ];
    $arquivo = lentidao_arquivo();
    if (is_file($arquivo) && filesize($arquivo) > LENTIDAO_MAX_BYTES) {
        lentidao_limpar(null, intdiv(LENTIDAO_MAX_BYTES, 2)); // raro: só se encher antes da manutenção
    }
    @file_put_contents($arquivo, json_encode($registro, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
}

/** Registros dos últimos $dias dias, mais recentes primeiro. */
function lentidao_ler(int $dias = LENTIDAO_DIAS): array
{
    $arquivo = lentidao_arquivo();
    if (!is_file($arquivo)) {
        return [];
    }
    $limite = time() - $dias * 86400;
    $registros = [];
    foreach (file($arquivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $linha) {
        $r = json_decode($linha, true);
        if (is_array($r) && isset($r['t'], $r['ms'], $r['pagina']) && $r['t'] >= $limite) {
            $registros[] = $r;
        }
    }
    return array_reverse($registros);
}

/** Agrupado por página: vezes, tempo típico (mediana), pior tempo, última vez. As que mais pesam primeiro. */
function lentidao_resumo(array $registros): array
{
    $grupos = [];
    foreach ($registros as $r) {
        $chave = $r['metodo'] . ' ' . $r['pagina'];
        $grupos[$chave] = $grupos[$chave] ?? ['pagina' => $r['pagina'], 'metodo' => $r['metodo'], 'tempos' => [], 'ultima' => 0, 'exemplo' => $r['url'] ?? $r['pagina']];
        $grupos[$chave]['tempos'][] = (int) $r['ms'];
        if ($r['t'] > $grupos[$chave]['ultima']) {
            $grupos[$chave]['ultima'] = (int) $r['t'];
            $grupos[$chave]['exemplo'] = $r['url'] ?? $r['pagina'];
        }
    }
    foreach ($grupos as &$g) {
        sort($g['tempos']);
        $g['vezes'] = count($g['tempos']);
        $g['mediana'] = $g['tempos'][intdiv($g['vezes'], 2)];
        $g['pior'] = end($g['tempos']);
        unset($g['tempos']);
    }
    unset($g);
    uasort($grupos, fn ($a, $b) => [$b['vezes'] * $b['mediana'], $b['pior']] <=> [$a['vezes'] * $a['mediana'], $a['pior']]);
    return array_values($grupos);
}

/**
 * Apaga registros com mais de LENTIDAO_DIAS dias (manutenção diária) e, se pedido,
 * guarda só os mais recentes até $maxBytes. Devolve quantos saíram.
 */
function lentidao_limpar(?int $agora = null, ?int $maxBytes = null): int
{
    $arquivo = lentidao_arquivo();
    if (!is_file($arquivo)) {
        return 0;
    }
    $limite = ($agora ?? time()) - LENTIDAO_DIAS * 86400;
    $alca = fopen($arquivo, 'c+');
    if (!$alca || !flock($alca, LOCK_EX)) {
        return 0;
    }
    $linhas = preg_split('/\n/', (string) stream_get_contents($alca), -1, PREG_SPLIT_NO_EMPTY);
    $manter = array_values(array_filter($linhas, function ($linha) use ($limite) {
        $r = json_decode($linha, true);
        return is_array($r) && ($r['t'] ?? 0) >= $limite;
    }));
    if ($maxBytes !== null) {
        $tamanho = 0;
        $recentes = [];
        foreach (array_reverse($manter) as $linha) {
            $tamanho += strlen($linha) + 1;
            if ($tamanho > $maxBytes) {
                break;
            }
            $recentes[] = $linha;
        }
        $manter = array_reverse($recentes);
    }
    $removidas = count($linhas) - count($manter);
    if ($removidas > 0) {
        ftruncate($alca, 0);
        rewind($alca);
        fwrite($alca, $manter ? implode("\n", $manter) . "\n" : '');
    }
    flock($alca, LOCK_UN);
    fclose($alca);
    return $removidas;
}

lentidao_iniciar();
