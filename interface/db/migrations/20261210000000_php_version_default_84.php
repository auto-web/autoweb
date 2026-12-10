<?php

use Phinx\Migration\AbstractMigration;

/*
 * PHP 8.4 is the default version of the new accounts (interface/lib/User.class.php). The existing accounts keep
 * their version.
 */
class PhpVersionDefault84 extends AbstractMigration {
    public function up(): void {
        $this->execute("ALTER TABLE autoweb_users MODIFY php_version VARCHAR(8) NOT NULL DEFAULT '8.4'");
    }

    public function down(): void {
        $this->execute("ALTER TABLE autoweb_users MODIFY php_version VARCHAR(8) NOT NULL DEFAULT '8.2'");
    }
}
