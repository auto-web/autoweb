<?php
/*
 * Writes PHP files that xgettext can read (run by development/update-translations.sh):
 * - each Twig template of the interface compiled to PHP: {{ 'Text'|trans }} becomes gettext("Text");
 * - the texts of interface/faq.ini, as _('Text') calls.
 * Usage: php development/extract.php <output directory>
 */
$interface = __DIR__ . '/../interface';
require_once $interface . '/vendor/autoload.php';

if ($argc !== 2 || !is_dir($argv[1])) {
    fwrite(STDERR, "Usage: php development/extract.php <output directory>\n");
    exit(1);
}
$output = $argv[1];

// Filter trans of twig_environment() (lib/I18n.php), without its configuration: config.php is not needed here
$twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader($interface . '/templates'));
$twig->addFilter(new \Twig\TwigFilter('trans', 'gettext'));
$templates = realpath($interface . '/templates');
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($templates, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    if ($file->getExtension() !== 'twig') {
        continue;
    }
    $name = substr($file->getPathname(), strlen($templates) + 1);
    $source = $twig->getLoader()->getSourceContext($name);
    file_put_contents($output . '/twig-' . str_replace('/', '-', $name) . '.php', $twig->compileSource($source));
}

$lines = ['<?php'];
foreach (parse_ini_file($interface . '/faq.ini', true, INI_SCANNER_NORMAL) as $question) {
    foreach (['section', 'question', 'answer'] as $key) {
        if (isset($question[$key])) {
            $lines[] = '_(' . var_export($question[$key], true) . ');';
        }
    }
}
file_put_contents($output . '/faq-ini.php', implode("\n", $lines) . "\n");
