<?php
require_once 'vendor/autoload.php';

require_once __DIR__ . '/lib/Config.class.php';

require_once __DIR__ . '/lib/I18n.php';
$twig = twig_environment();


require_once 'lib/User.class.php';
require_once 'lib/Job.class.php';

//TODO: recaptcha

if (isset($_POST['email'])) {
    $messages = [];
    // Active accounts only: no password of a pending (not created yet) or disabled account
    $user = User::getUsers(['email' => $_POST['email'], 'status' => User::STATUS_ACTIVE]);
    if (count($user) == 1) {
        if (Job::addJob('send_password', json_encode([['user_id' => $user[0]->id]]))) {
            $messages[] = ['type' => 'success', 'message' => _('The password is being sent...')];
        } else {
            $messages[] = ['type' => 'danger', 'message' => _('The operation failed.')];
        }
    }
}

echo $twig->render('admin/password.twig', ['captcha_pubkey' => Config::getValue('captcha_pubkey'), 'domain_name' => Config::getValue('domain_name'), 'messages' => $messages]);
