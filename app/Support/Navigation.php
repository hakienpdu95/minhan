<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/** Menu của một người dùng theo config/navigation.php. Chỉ quyết định ẩn/hiện, không thay cho kiểm tra quyền ở route. */
final class Navigation
{
    /** @return array<string, array{label: string, items: list<array>}> bỏ các nhóm không còn mục nào */
    public static function groups(?User $user): array
    {
        $groups = [];
        foreach (config('navigation.groups') as $key => $group) {
            $items = [];
            foreach ($group['items'] as $item) {
                if (! self::visible($item, $user)) {
                    continue;
                }
                $item['active']   = request()->routeIs(self::pattern($item['route']));
                $item['children'] = array_values(array_filter($item['children'] ?? [], fn ($child) => self::visible($child, $user)));
                $items[]          = $item;
            }
            if ($items !== []) {
                $groups[$key] = ['label' => $group['label'], 'items' => $items];
            }
        }

        return $groups;
    }

    /**
     * Các bước thu thập số liệu của một kỳ. Bước ngoài quyền vẫn hiện (không có liên kết) để ai cũng thấy mình ở đâu trong quy trình.
     *
     * @return list<array{label: string, url: ?string, active: bool}>
     */
    public static function steps(?User $user): array
    {
        $period = request()->query('period');
        $query  = is_string($period) && Str::isUuid($period) ? ['period' => $period] : [];
        $step   = fn (array $item, string $label) => [
            'label'  => $label,
            'url'    => self::visible($item, $user) ? route($item['route'], $query) : null,
            'active' => request()->routeIs(self::pattern($item['route'])),
        ];
        $items = array_values(array_filter(config('navigation.groups.data.items'), fn ($item) => isset($item['step'])));

        // Kỳ được lập ở bước đầu và cũng được duyệt, chốt ở chính trang đó.
        return [...array_map(fn ($item) => $step($item, $item['step']), $items), $step($items[0], 'Duyệt, chốt kỳ')];
    }

    /** Đường dẫn tới một mục menu, hoặc null nếu người dùng không vào được trang đó. */
    public static function link(string $route, ?User $user, array $query = []): ?string
    {
        foreach (config('navigation.groups') as $group) {
            foreach ($group['items'] as $item) {
                if ($item['route'] === $route) {
                    return self::visible($item, $user) ? route($route, $query) : null;
                }
            }
        }

        return null;
    }

    private static function visible(array $item, ?User $user): bool
    {
        if (($item['phase'] ?? 1) === 2 && ! config('navigation.show_phase_two')) {
            return false;
        }

        // Không gọi can() với tên quyền: quyền nhạy cảm bị từ chối sẽ ghi nhật ký ở mỗi lần tải trang.
        return match (true) {
            isset($item['permissions']) => $user !== null && ($user->hasRole('super-admin') || $user->hasAnyPermission($item['permissions'])),
            isset($item['policy'])      => $user !== null && $user->can(...$item['policy']),
            isset($item['when'])        => $user !== null && $item['when']($user),
            default                     => true,
        };
    }

    private static function pattern(string $route): string
    {
        return str_ends_with($route, '.index') ? Str::beforeLast($route, 'index') . '*' : $route;
    }
}
