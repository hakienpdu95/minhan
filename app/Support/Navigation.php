<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/** Menu của một người dùng theo config/navigation.php. Chỉ quyết định ẩn/hiện, không thay cho kiểm tra quyền ở route. */
final class Navigation
{
    /** @return array<string, array{label: string, items: list<array>, collapsed: bool}> bỏ các nhóm không còn mục nào */
    public static function groups(?User $user): array
    {
        $groups = [];
        foreach (config('navigation.groups') as $key => $group) {
            if (($group['hide_from_super_admin'] ?? false) && $user?->hasRole('super-admin')) {
                continue;
            }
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
                $groups[$key] = ['label' => $group['label'], 'items' => $items, 'collapsed' => ($group['collapsed'] ?? false)];
            }
        }

        return $groups;
    }

    /**
     * Các bước thu thập số liệu của một kỳ. Bước ngoài quyền vẫn hiện (không có liên kết) để ai cũng thấy mình ở đâu trong quy trình.
     *
     * @return list<array{label: string, route: string, url: ?string, active: bool}>
     */
    public static function steps(?User $user, ?string $periodId = null): array
    {
        $query = $periodId ? ['period' => $periodId] : [];
        $steps = array_map(fn (array $item) => [
            'label'  => $item['step'],
            'route'  => $item['route'],
            'url'    => self::visible($item, $user) ? route($item['route'], $query) : null,
            'active' => request()->routeIs(self::pattern($item['route'])),
        ], array_values(array_filter(config('navigation.groups.data.items'), fn ($item) => isset($item['step']))));

        // Bước đầu là danh sách kỳ; bước cuối là trang của chính kỳ đang làm, nơi gửi duyệt và chốt.
        $detail = 'backend.reporting-periods.show';
        $steps[0]['active'] = $steps[0]['active'] && ! request()->routeIs($detail);

        return [...$steps, ['label' => 'Duyệt, chốt kỳ', 'route' => $detail,
            'url' => $steps[0]['url'] && $periodId ? route($detail, $periodId) : null, 'active' => request()->routeIs($detail)]];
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

    /**
     * Mục menu của một trang, để đường dẫn đầu trang dùng đúng tên và nhóm như menu. Tính cả mục đang ẩn vì thuộc Giai đoạn 2.
     *
     * @return array{group: string, label: string, url: ?string}|null
     */
    public static function place(string $route, ?User $user): ?array
    {
        foreach (config('navigation.groups') as $group) {
            foreach ($group['items'] as $item) {
                if ($item['route'] === $route) {
                    return ['group' => $group['label'], 'label' => $item['label'], 'url' => self::visible(['phase' => 1] + $item, $user) ? route($route) : null];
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
