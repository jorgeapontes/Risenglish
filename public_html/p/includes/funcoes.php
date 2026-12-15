<?php
/**
 * Funções utilitárias comuns da área logada.
 * Carregado por includes/conexao.php, então fica disponível em todas as páginas.
 */

if (!function_exists('js')) {
    /**
     * Converte um valor PHP em literal JavaScript para usar dentro de blocos <script>.
     * Use SEM aspas em volta:   var nome = <?= js($nome) ?>;
     * Os flags JSON_HEX_* trocam ' " < > & por \u00XX, então o texto não fecha a string JS
     * nem o </script>.
     */
    function js($valor): string
    {
        $json = json_encode($valor, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        return $json === false ? 'null' : $json;
    }
}

if (!function_exists('js_attr')) {
    /**
     * Mesmo que js(), já escapado para ficar dentro de um atributo HTML entre aspas
     * duplas (onclick, onchange, onsubmit). Use SEM aspas em volta:
     *     onclick="abrir(<?= js_attr($nome) ?>)"
     * As aspas da string JSON viram &quot;, que o navegador decodifica antes de rodar o JS.
     * (Não use htmlspecialchars('...') dentro de aspas simples: o navegador decodifica o
     * &#039; e o apóstrofo fecha a string JS.)
     */
    function js_attr($valor): string
    {
        return htmlspecialchars(js($valor), ENT_QUOTES, 'UTF-8');
    }
}
