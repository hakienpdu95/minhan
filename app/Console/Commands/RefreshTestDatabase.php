<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/** Chép CSDL đang dùng sang CSDL "<tên>_test" để chạy test. Chỉ đọc CSDL gốc; CSDL test bị thay toàn bộ. */
class RefreshTestDatabase extends Command
{
    protected $signature = 'test:database';

    protected $description = 'Tạo lại CSDL test (<tên>_test) từ CSDL đang dùng';

    public function handle(): int
    {
        $config = DB::connection()->getConfig();
        $source = $config['database'];
        if (app()->isProduction() || ! in_array($config['driver'], ['mysql', 'mariadb'], true) || str_ends_with($source, '_test')) {
            $this->error('Chỉ chạy ở môi trường phát triển, trên CSDL MySQL/MariaDB gốc.');

            return self::FAILURE;
        }
        $target = "{$source}_test";
        DB::statement("DROP DATABASE IF EXISTS `{$target}`");
        DB::statement("CREATE DATABASE `{$target}` CHARACTER SET {$config['charset']} COLLATE {$config['collation']}");

        $login = '-h ' . escapeshellarg($config['host']) . ' -P ' . escapeshellarg((string) $config['port']) . ' -u ' . escapeshellarg($config['username']);
        Process::env(['MYSQL_PWD' => (string) $config['password']])->timeout(300)
            ->run(['bash', '-o', 'pipefail', '-c', "mysqldump {$login} --single-transaction " . escapeshellarg($source) . " | mysql {$login} " . escapeshellarg($target)])->throw();
        // CSDL gốc có thể chưa chạy migration của nhánh đang làm; chỉ chạy tiếp trên bản _test.
        Process::path(base_path())->env(['DB_DATABASE' => $target])->timeout(600)->run([PHP_BINARY, 'artisan', 'migrate', '--force'])->throw();
        $this->info("Đã chép {$source} sang {$target} và chạy migration còn thiếu trên {$target}.");

        return self::SUCCESS;
    }
}
