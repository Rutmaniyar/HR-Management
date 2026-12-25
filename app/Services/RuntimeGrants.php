<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class RuntimeGrants
{
    // Print for DBA review. Grants are additive and require a fresh, unprivileged account.
    public static function statements(PDO $db, string $user, string $host): iterable
    {
        $network = explode('/', $host);
        $validHost = preg_match('/^[a-zA-Z0-9.:-]+$/D', $host);
        if (count($network) === 2 && filter_var($network[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            && preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.)/', $network[0])
            && filter_var($network[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $mask = sprintf('%032b', ip2long($network[1]));
            $validHost = preg_match('/^1{16,32}0*$/D', $mask)
                && (ip2long($network[0]) & ip2long($network[1])) === ip2long($network[0]);
        }
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $user) || !$validHost) {
            throw new \InvalidArgumentException('Use a simple username and an exact host or private network with a dotted IPv4 netmask (/16 or narrower).');
        }
        $schema = str_replace('`', '``', $db->query('SELECT DATABASE()')->fetchColumn());
        foreach ($db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $rights = match ($table) {
                'activity_logs' => 'SELECT, INSERT',
                'employees', 'users' => 'SELECT, INSERT, UPDATE', // prevent ON DELETE SET NULL on audit references
                'migrations' => 'SELECT',
                default => 'SELECT, INSERT, UPDATE, DELETE',
            };
            $name = str_replace('`', '``', $table);
            yield "GRANT $rights ON `$schema`.`$name` TO '$user'@'$host';";
        }
    }
}
