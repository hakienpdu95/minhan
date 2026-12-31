<?php

namespace App\Console\Commands;

use App\Enums\AccountLifecycleStatus as Status;
use App\Models\User;
use App\Support\DemoData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;

class LockDemoAccounts extends Command
{
    protected $signature = 'accounts:lock-demo {--all : Gồm cả tài khoản mau-* của lệnh sample:core-twin} {--unlock : Mở lại} {--force : Không hỏi lại}';

    protected $description = 'Khóa 10 tài khoản mẫu @demo.test và đăng xuất chúng khỏi mọi thiết bị; --unlock để mở lại';

    public function handle(): int
    {
        [$from, $to] = $this->option('unlock') ? [Status::Suspended, Status::Active] : [null, Status::Suspended];
        $demo  = User::where('email', 'like', '%' . DemoData::DOMAIN)->orderBy('email')->get();
        $named = array_map(fn (string $name) => $name . DemoData::DOMAIN, DemoData::ACCOUNTS);
        $scope = $this->option('all') ? $demo : $demo->whereIn('email', $named);
        $users = $scope->filter(fn (User $user) => $from ? $user->status === $from : $user->canLogin() && $user->status !== $to);

        $users->isEmpty() ? $this->info('Không có tài khoản nào cần đổi.') : $this->table(['Tài khoản', 'Đang là'], $users->map(fn (User $user) => [$user->email, $user->status->label()]));
        if ($users->isNotEmpty() && ($this->option('force') || $this->confirm("Đổi {$users->count()} tài khoản trên CSDL " . DB::getDatabaseName() . " thành \"{$to->label()}\"?"))) {
            DB::transaction(function () use ($users, $to) {
                foreach ($users as $user) {
                    $user->forceFill(['status' => $to, 'remember_token' => null])->save();
                    ActivityLogger::record('User', $to === Status::Active ? 'demo_account.unlocked' : 'demo_account.locked', $user);
                }
                config('session.driver') === 'database' && DB::table(config('session.table'))->whereIn('user_id', $users->modelKeys())->delete();
            });
            $this->info("Đã đổi {$users->count()} tài khoản.");
        }

        $open = User::where('email', 'like', '%' . DemoData::DOMAIN)->get()->filter->canLogin()->count();
        $open && ! $this->option('unlock') && $this->warn("Còn {$open} tài khoản mẫu đăng nhập được." . ($this->option('all') ? '' : ' Thêm --all để khóa cả tài khoản mau-*.'));

        return self::SUCCESS;
    }
}
