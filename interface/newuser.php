<?php
require_once 'vendor/autoload.php';

require_once __DIR__ . '/lib/Config.class.php';

require_once __DIR__ . '/lib/I18n.php';
$twig = twig_environment();

require_once 'lib/User.class.php';

list($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']) = explode(':', base64_decode(substr($_SERVER['HTTP_AUTHORIZATION'], 6)));

$admin = User::getUsers(['unix_username' => $_SERVER['PHP_AUTH_USER'], 'unix_password' => $_SERVER['PHP_AUTH_PW'], 'is_admin' => true]);

if (count($admin) == 1) {
    $_SESSION['admin'] = $admin[0];
    $is_admin = true;
} elseif ($_SESSION['admin']) {
    ;
} else {
    header('WWW-Authenticate: Basic realm="AutoWeb"');
    header('HTTP/1.0 401 Unauthorized');
    echo _('Access denied');
    exit();
}

require_once 'lib/Job.class.php';

/**
 * Writes new accounts in the database with their create_users job, in one transaction: if one of them is
 * wrong, nothing is created. They stay pending until the robot has created them on the system.
 *
 * @param array $rows Accounts by label shown in the errors (e.g. "Ligne 3"): ['first_name' => string,
 *                    'last_name' => string, 'email' => string, 'description' => string]
 * @return string[] Errors, one per wrong account; empty when the accounts and the job are written
 */
function create_accounts($rows) {
    $errors = [];
    $jobs_data = [];
    $pdo = connect();
    $pdo->beginTransaction();

    foreach ($rows as $label => $row) {
        $user = new User;
        $user->first_name = trim($row['first_name'] ?? '');
        $user->last_name = trim($row['last_name'] ?? '');
        $user->email = trim($row['email'] ?? '');
        $user->description = trim($row['description'] ?? '');
        $user->quota = new Quota();
        $user->quota->quota_limit = Config::getValue('quotas_default');

        if ($user->first_name === '' || $user->last_name === '') {
            $errors[] = sprintf(_('%s: first name or last name missing.'), $label);
            continue;
        }
        if (!filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = sprintf(_('%s: invalid e-mail "%s".'), $label, $user->email);
            continue;
        }
        // Same connection: sees the accounts written before in this transaction, so no login nor e-mail twice
        try {
            $user->generate_user_info();
        } catch (Exception $e) {
            $errors[] = sprintf(_('%s: %s'), $label, $e->getMessage());
            continue;
        }
        if (!User::insertUser($user)) {
            $errors[] = sprintf(_('%s: cannot be saved (login or e-mail already used).'), $label);
            continue;
        }
        $jobs_data[] = ['user_id' => $user->id];
    }

    if (!$errors && !$jobs_data) {
        $errors[] = _('No account to create.');
    }
    // Only the ids: the robot reads the accounts in the database
    if (!$errors && !Job::addJob('create_users', json_encode($jobs_data))) {
        $errors[] = _('The creation job could not be started.');
    }

    if ($errors) {
        $pdo->rollBack();
    } else {
        $pdo->commit();
    }
    return $errors;
}

/**
 * Messages to show after create_accounts(): the creation is refused as a whole, with the wrong accounts.
 *
 * @param string[] $errors  Errors returned by create_accounts()
 * @param string   $success Message shown when there is no error
 * @return array Messages: ['type' => success|danger, 'message' => string]
 */
function accounts_messages($errors, $success) {
    if (!$errors) {
        return [['type' => 'success', 'message' => $success]];
    }
    $messages = [['type' => 'danger', 'message' => _('Creation refused, no account was created. Fix, then try again:')]];
    foreach ($errors as $error) {
        $messages[] = ['type' => 'danger', 'message' => $error];
    }
    return $messages;
}

$messages = [];

if (isset($_FILES['new_users_info'])) {

    $handle = fopen($_FILES['new_users_info']['tmp_name'], 'r');
    if (!$handle) {
        echo _('Unable to open the file.');
    }

    // Removes header
    $header_rows = fgetcsv($handle, 1024);
    $header_indexes = array_flip($header_rows);
    $required_headers = ['first_name', 'last_name', 'email', 'description'];

    if (empty($header_indexes)) {
            echo _('Missing arguments in CSV (did you change the first row?)');
        exit();
    }

    $keys = array_keys($header_indexes);
    sort($keys);
    sort($required_headers);
    if ($required_headers !== $keys) {
            echo _('Missing or extra arguments in CSV (did you change the first row?)');
        exit();
    }

    // Accounts by line number of the file (the header is line 1)
    $rows = [];
    $line = 1;
    while (($fields = fgetcsv($handle, 1024)) !== false) {
        $line++;
        // Empty line
        if ($fields === [null]) {
            continue;
        }
        $row = [];
        foreach ($required_headers as $header) {
            $row[$header] = $fields[$header_indexes[$header]] ?? '';
        }
        $rows[sprintf(_('Line %d'), $line)] = $row;
    }

    $messages = accounts_messages(create_accounts($rows),
        sprintf(_('The creation job of %d account(s) was started...'), count($rows)));
}

if (isset($_POST['first_name'])) {
    $messages = accounts_messages(create_accounts([_('Account') => $_POST]),
        _('The creation job of the account was started...'));
}

echo $twig->render('admin/newuser.twig', ['domain_name' => Config::getValue('domain_name'), 'messages' => $messages, 'is_admin' => $is_admin]);
