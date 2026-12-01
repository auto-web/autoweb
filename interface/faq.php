<?php
require_once 'vendor/autoload.php';

require_once __DIR__ . '/lib/Config.class.php';

require_once __DIR__ . '/lib/I18n.php';
$twig = twig_environment();

require_once __DIR__ . '/lib/Faq.class.php';

echo $twig->render('public/faq.twig', [
    'domain_name' => Config::getValue('domain_name'),
    'sections' => Faq::sections(),
]);
