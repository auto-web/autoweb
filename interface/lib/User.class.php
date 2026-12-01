<?php
require_once dirname(__FILE__).'/connect.php';

require_once __DIR__ . '/Config.class.php';
require_once __DIR__ . '/Quota.class.php';

class User {

    // Logins never given to a new account: the MariaDB accounts and databases of the server (the login is also
    // the name of the MySQL user and of its database; "ansible" is the default ansible_mysql_login)
    const RESERVED_LOGINS = ['root', 'mysql', 'sys', 'autoweb', 'phpmyadmin', 'sendmailwrapper', 'ansible'];

    // Status of an account: pending from its creation in the interface until the robot has created it on the
    // system, then active or inactive
    const STATUS_PENDING = 'pending';
    const STATUS_ACTIVE = 'active';
    const STATUS_INACTIVE = 'inactive';

    public $id;
    public $first_name;
    public $last_name;

    public $unix_username;
    public $unix_password;
    public $mysql_username;
    public $mysql_password;

    public $email;
    public $domain_name;
    public $php_version;
    public $description;

    public $is_admin;
    public $status;

    public $quota;

    /**
     * Sets the properties from a row of autoweb_users.
     *
     * @param string $id             Id of the account (same value as the logins)
     * @param string $first_name     First name
     * @param string $last_name      Last name
     * @param string $unix_username  Unix login (SSH/SFTP)
     * @param string $unix_password  Unix password
     * @param string $mysql_username MariaDB user, also the name of its database
     * @param string $mysql_password MariaDB password
     * @param string $email          E-mail
     * @param string $domain_name    Domain of the site: <login>.<domain_users>
     * @param string $php_version    PHP version of the site, e.g. "8.2"
     * @param string $description    Free text of the admin
     * @param bool   $is_admin       Admin of the web interface
     * @param string $status         STATUS_PENDING, STATUS_ACTIVE or STATUS_INACTIVE
     * @param Quota  $quota          Quota of the account
     * @return void
     */
    private function load($id, $first_name, $last_name, $unix_username,
    $unix_password, $mysql_username, $mysql_password, $email, $domain_name, $php_version,
    $description, $is_admin, $status, $quota) {
        $this->id =             $id;
        $this->first_name =     $first_name;
        $this->last_name =      $last_name;
        $this->unix_username =  $unix_username;
        $this->unix_password =  $unix_password;
        $this->mysql_username = $mysql_username;
        $this->mysql_password = $mysql_password;
        $this->email =          $email;
        $this->domain_name =    $domain_name;
        $this->php_version =    $php_version;
        $this->description =    $description;
        $this->is_admin =       $is_admin;
        $this->status =         $status;
        $this->quota =          $quota;
    }

    /**
     * Sets a new random password (16 letters and digits), the same for unix and MariaDB. Not saved.
     *
     * @return void
     */
    public function generate_user_password() {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $password = substr(str_shuffle($chars), 0, 16);

        $this->unix_password = $password;
        $this->mysql_password = $password;
    }

    /**
     * Whether a login cannot be given to a new account: in RESERVED_LOGINS, or existing system user (root,
     * daemon, admin of the server...). The robot checks it again before running Ansible
     * (robot/tasks/validate_args.yml).
     *
     * @param string $uid Login
     * @return bool
     */
    private static function isReservedLogin($uid) {
        return in_array($uid, self::RESERVED_LOGINS, true) || posix_getpwnam($uid) !== false;
    }

    /**
     * Login made of the first letters of the first name and the last name, without accents, in lowercase
     * letters and digits only, 32 characters at most.
     *
     * @param int $first_name_length Number of letters of the first name (more on each try of generate_user_info())
     * @return string Login, may be empty
     */
    private function generate_uid($first_name_length = 1) {
        $uid = preg_replace('/[^a-z0-9]/', '',
        strtolower(
            substr(iconv('UTF-8', 'ASCII//TRANSLIT', $this->first_name), 0, $first_name_length) .
            iconv('UTF-8', 'ASCII//TRANSLIT', $this->last_name)
        ));
        $uid = substr($uid, 0, 32);
        return $uid;
    }

    /**
     * Sets the generated values of a new account from its first name, last name and e-mail: login (not used in
     * the database nor reserved, up to 6 tries), password, domain, PHP 8.2, not admin, status pending. Not saved.
     *
     * @return bool true
     * @throws Exception When the login is empty or not original after 6 tries, or the e-mail is already used
     */
    public function generate_user_info() {
        global $domain_name;

        $uid = $this->generate_uid();

        if (!preg_match('/^[a-z0-9]+$/', $uid)) {
            throw new Exception(_('Generated UID looks corrupted.'));
            return false;
        }

        $tries = 1;
        while ((self::getUserById($uid) || self::isReservedLogin($uid)) && $tries < 6) {
            $tries++;
            $uid = $this->generate_uid($tries);
        }
        if ($tries >= 6) {
            throw new Exception(_('Cannot calculate an original UID after 6 attempts.'));
            return false;
        }

        if ($this->getUserByEmail($this->email)) {
                throw new Exception(sprintf(_('The user email %s already exists in database.'), $this->email));
                return false;
        }

        $this->id = $uid;
        $this->unix_username = $uid;
        $this->mysql_username = $uid;

        $this->generate_user_password();

        $this->domain_name = $this->unix_username . '.' . Config::getValue('domain_name');

        $this->is_admin = false;
        $this->status = self::STATUS_PENDING;
        $this->php_version = '8.2';

        return true;
    }

    /**
     * Loads an account and its quota from User Id.
     *
     * @param string $id Id of the account
     * @return bool true when found, false otherwise or on a database error
     */
    public function loadUserByID($id) {
        $pdo = connect();

        $sql = 'SELECT * FROM autoweb_users WHERE autoweb_users.id = :id';
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue('id', $id, PDO::PARAM_STR);

        try {
            $stmt->execute();
            if ($stmt->rowCount() == 1) {
                $result = $stmt->fetch(PDO::FETCH_OBJ);

                $quota = new Quota();
                $quota->loadQuotaByUserID($result->id);

                $this->load(
                        $result->id,
                        $result->first_name,
                        $result->last_name,
                        $result->unix_username,
                        $result->unix_password,
                        $result->mysql_username,
                        $result->mysql_password,
                        $result->email,
                        $result->domain_name,
                        $result->php_version,
                        $result->description,
                        $result->is_admin,
                        $result->status,
                        $quota
                    );

                return true;
            }
            return false;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Loads an account and its quota from Email.
     *
     * @param string $email E-mail of the account
     * @return bool true when found, false otherwise or on a database error
     */
    public function loadUserByEmail($email) {
        $pdo = connect();

        $sql = 'SELECT * FROM autoweb_users WHERE autoweb_users.email = :email';
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue('email', $email, PDO::PARAM_STR);

        try {
            $stmt->execute();
            if ($stmt->rowCount() == 1) {
                $result = $stmt->fetch(PDO::FETCH_OBJ);

                $quota = new Quota();
                $quota->loadQuotaByUserID($result->id);

                $this->load(
                        $result->id,
                        $result->first_name,
                        $result->last_name,
                        $result->unix_username,
                        $result->unix_password,
                        $result->mysql_username,
                        $result->mysql_password,
                        $result->email,
                        $result->domain_name,
                        $result->php_version,
                        $result->description,
                        $result->is_admin,
                        $result->status,
                        $quota
                    );

                return true;
            }
            return false;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Saves all the properties of this account, and its quota (Quota::storeQuota()).
     *
     * @return bool false when the quota or the account cannot be saved
     */
    public function storeUser() {

        if ( $this->quota->storeQuota() === false ) {
            return false;
        }

        $pdo = connect();

        $sql = 'UPDATE autoweb_users SET first_name = :first_name, last_name = :last_name, unix_username = :unix_username,
                                unix_password = :unix_password, mysql_username = :mysql_username, mysql_password = :mysql_password,
                                email = :email, domain_name = :domain_name, php_version = :php_version, description = :description,
                                is_admin = :is_admin, status = :status
                WHERE autoweb_users.id = :id';
        $stmt = $pdo->prepare($sql);

        $stmt->bindValue('id', $this->id, PDO::PARAM_STR);
        $stmt->bindValue('first_name', $this->first_name, PDO::PARAM_STR);
        $stmt->bindValue('last_name', $this->last_name, PDO::PARAM_STR);
        $stmt->bindValue('unix_username', $this->unix_username, PDO::PARAM_STR);
        $stmt->bindValue('unix_password', $this->unix_password, PDO::PARAM_STR);
        $stmt->bindValue('mysql_username', $this->mysql_username, PDO::PARAM_STR);
        $stmt->bindValue('mysql_password', $this->mysql_password, PDO::PARAM_STR);
        $stmt->bindValue('email', $this->email, PDO::PARAM_STR);
        $stmt->bindValue('domain_name', $this->domain_name, PDO::PARAM_STR);
        $stmt->bindValue('php_version', $this->php_version, PDO::PARAM_STR);
        $stmt->bindValue('description', $this->description, PDO::PARAM_STR);
        $stmt->bindValue('is_admin', $this->is_admin, PDO::PARAM_BOOL);
        $stmt->bindValue('status', $this->status, PDO::PARAM_STR);

        try {
            $stmt->execute();
            return true;
        } catch (Exception $e) {
            return false;
        }

    }

    /**
     * Saves only the status of this account, e.g. pending to active once the robot has created it.
     *
     * @param string $status STATUS_PENDING, STATUS_ACTIVE or STATUS_INACTIVE
     * @return bool false on a database error
     */
    public function setStatus($status) {
        $pdo = connect();

        $sql = 'UPDATE autoweb_users SET status = :status WHERE autoweb_users.id = :id';
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue('id', $this->id, PDO::PARAM_STR);
        $stmt->bindValue('status', $status, PDO::PARAM_STR);

        try {
            $stmt->execute();
            $this->status = $status;
            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Deletes this account from the database (its quota row follows the foreign key).
     *
     * @return bool false on a database error
     */
    public function removeUser() {
        $pdo = connect();

        $sql = 'DELETE FROM autoweb_users WHERE autoweb_users.id = :id';
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue('id', $this->id, PDO::PARAM_STR);

        try {
            $stmt->execute();
            return true;
        } catch (Exception $e) {
            return false;
        }

    }


    /**
     * Inserts a new account and its quota row (quota_used 0, quota_limit of $user->quota).
     *
     * @param User $user Account with all its properties set (generate_user_info())
     * @return bool false when the account (e.g. id or e-mail already used) or its quota cannot be inserted
     */
    public static function insertUser($user) {
        $pdo = connect();

        $sql = 'INSERT INTO autoweb_users (id, first_name, last_name, unix_username, unix_password, mysql_username, mysql_password, email,
                                    domain_name, php_version, description, is_admin, status)
                    VALUES (:id, :first_name, :last_name, :unix_username, :unix_password, :mysql_username, :mysql_password, :email,
                                    :domain_name, :php_version, :description, :is_admin, :status)';
        $stmt = $pdo->prepare($sql);

        $stmt->bindValue('id', $user->id, PDO::PARAM_STR);
        $stmt->bindValue('first_name', $user->first_name, PDO::PARAM_STR);
        $stmt->bindValue('last_name', $user->last_name, PDO::PARAM_STR);
        $stmt->bindValue('unix_username', $user->unix_username, PDO::PARAM_STR);
        $stmt->bindValue('unix_password', $user->unix_password, PDO::PARAM_STR);
        $stmt->bindValue('mysql_username', $user->mysql_username, PDO::PARAM_STR);
        $stmt->bindValue('mysql_password', $user->mysql_password, PDO::PARAM_STR);
        $stmt->bindValue('email', $user->email, PDO::PARAM_STR);
        $stmt->bindValue('domain_name', $user->domain_name, PDO::PARAM_STR);
        $stmt->bindValue('php_version', $user->php_version, PDO::PARAM_STR);
        $stmt->bindValue('description', $user->description, PDO::PARAM_STR);
        $stmt->bindValue('is_admin', $user->is_admin, PDO::PARAM_BOOL);
        $stmt->bindValue('status', $user->status, PDO::PARAM_STR);

        try {
            $stmt->execute();
        } catch (Exception $e) {
            return false;
        }

        $quota = new Quota();
        $quota->user_id = $user->id;
        $quota->quota_used = 0;
        $quota->quota_limit = $user->quota->quota_limit;

        // false: the account is written without its quota (newuser.php then cancels its transaction)
        return Quota::insertQuota($quota);

    }

    /**
     * Returns all the accounts, with their quota.
     *
     * @return User[] Empty on a database error
     */
    public static function getAllUsers() {

        $pdo = connect();

        $sql = 'SELECT * FROM autoweb_users';
        $stmt = $pdo->prepare($sql);

        try {
            $stmt->execute();
            $results = $stmt->fetchAll(PDO::FETCH_OBJ);
            $users = array();

            foreach ($results as $result) {
                $user = new User();
                $quota = new Quota();
                $quota->loadQuotaByUserID($result->id);
                $user->load(    $result->id,
                                $result->first_name,
                                $result->last_name,
                                $result->unix_username,
                                $result->unix_password,
                                $result->mysql_username,
                                $result->mysql_password,
                                $result->email,
                                $result->domain_name,
                                $result->php_version,
                                $result->description,
                                $result->is_admin,
                                $result->status,
                                $quota
                            );

                $users[] = $user;
            }

            return $users;

        } catch (Exception $e) {
            return array();
        }

    }

    /**
     * Returns all accounts with corresponding e-mail.
     *
     * @param string $email E-mail
     * @return User[] At most one account (unique e-mail), empty when none
     */
    public static function getUserByEmail($email) {
        return self::getUsers(['email' => $email]);
    }
    /**
     * Accounts with this id.
     *
     * @param string $id Id of the account
     * @return User[] At most one account, empty when none
     */
    public static function getUserById($id) {

        return self::getUsers(['id' => $id]);
    }

    /**
     * Returns accounts matching all the filters, with their quota.
     *
     * @param array $filters Values by column of autoweb_users, all equal (e.g. ['status' => User::STATUS_ACTIVE,
     *                       'is_admin' => false]); is_admin is compared as a boolean
     * @return User[] Empty when none or on a database error
     */
    public static function getUsers($filters) {

        $pdo = connect();

        $sql = 'SELECT * FROM autoweb_users WHERE ';
        foreach ($filters as $filter => $value) {
            if ($filter === array_key_first($filters)) {
                $sql .= 'autoweb_users.' . $filter . ' = :' .$filter;
            } else {
                $sql .= ' AND autoweb_users.' . $filter . ' = :' .$filter;
            }
        }

        $stmt = $pdo->prepare($sql);
        foreach ($filters as $filter => $value) {
            $dataType = PDO::PARAM_STR;

            if ($filter == 'is_admin') {
                $dataType = PDO::PARAM_BOOL;
            }

            $stmt->bindValue($filter, $value, $dataType);
        }

        try {
            $stmt->execute();
            $results = $stmt->fetchAll(PDO::FETCH_OBJ);
            $users = array();

            foreach ($results as $result) {
                $user = new User();
                $quota = new Quota();
                $quota->loadQuotaByUserID($result->id);
                $user->load(    $result->id,
                                $result->first_name,
                                $result->last_name,
                                $result->unix_username,
                                $result->unix_password,
                                $result->mysql_username,
                                $result->mysql_password,
                                $result->email,
                                $result->domain_name,
                                $result->php_version,
                                $result->description,
                                $result->is_admin,
                                $result->status,
                                $quota
                            );

                $users[] = $user;
            }

            return $users;

        } catch (Exception $e) {
            return array();
        }

    }
}
