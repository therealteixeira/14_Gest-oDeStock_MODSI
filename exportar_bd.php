<?php
require_once __DIR__ . '/config.php';

$pasta = __DIR__ . '/exportacao_' . date('Ymd_His');
mkdir($pasta, 0775, true);

$pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

// colunas que não vão para o CSV (vazio = exporta tudo)
$ignorar = [];

foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tabela) {
    $linhas = $pdo->query("SELECT * FROM `$tabela`")->fetchAll();
    $f = fopen("$pasta/$tabela.csv", 'w');
    fwrite($f, "\xEF\xBB\xBF");   
    if ($linhas) {
        $cols = array_values(array_diff(array_keys($linhas[0]), $ignorar));
        fputcsv($f, $cols, ';');
        foreach ($linhas as $l) {
            fputcsv($f, array_map(fn($c) => $l[$c], $cols), ';');
        }
    }
    fclose($f);
    echo str_pad($tabela, 32) . count($linhas) . " linhas\n";
}
echo "\nFicheiros em: $pasta\n";
