<?php
require_once 'vendor/autoload.php';

require_once __DIR__ . '/lib/Config.class.php';

require_once __DIR__ . '/lib/I18n.php';
$twig = twig_environment();

echo $twig->render('public/index.twig', ['domain_name' => Config::getValue('domain_name')]);
