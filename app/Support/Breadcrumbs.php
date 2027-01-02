<?php

namespace App\Support;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/** Đường dẫn ở đầu mỗi trang, suy ra từ tên route. */
class Breadcrumbs
{
    /** Actions that consume a route model binding for the previous resource. */
    private const MODEL_ACTIONS = ['show', 'edit', 'update', 'destroy'];

    /** All CRUD action names (last segment gets special treatment). */
    private const CRUD_ACTIONS = ['index', 'show', 'create', 'edit', 'store', 'update', 'destroy'];

    /**
     * Trang chủ › nhóm menu › danh sách › bản ghi › thao tác. Tên và nhóm lấy từ menu (config/navigation.php); phần không có trong menu
     * lấy từ config/breadcrumbs.php.
     *
     * @param  string|Htmlable|null  $current  tên trang đặt bằng @section('crumb', ...): tên bản ghi ở trang xem, sửa; tên việc ở trang khác
     * @return list<array{label: string|Htmlable, url: ?string, active: bool}>
     */
    public function generate(string|Htmlable|null $current = null): array
    {
        $route = request()->route();
        $name  = $route?->getName() ?? '';
        if (! $route) {
            return [];
        }

        $crumbs = [$this->crumb('Trang chủ', route('backend.dashboard'))];
        $parts  = $name === '' ? [] : explode('.', $name);
        $prefix = '';
        while ($parts && in_array($parts[0], (array) config('breadcrumbs.skip_root_segments', ['backend']), true)) {
            $prefix .= array_shift($parts) . '.';
        }
        if ($parts && $name !== 'backend.dashboard') {
            $crumbs = [...$crumbs, ...$this->trail($name, $prefix, $parts, $route->parameters(), $current)];
        }
        $crumbs[count($crumbs) - 1]['active'] = true;

        return $crumbs;
    }

    /** @param  list<string>  $parts */
    private function trail(string $name, string $prefix, array $parts, array $params, string|Htmlable|null $current): array
    {
        $user = request()->user();
        if ($place = Navigation::place($name, $user)) {
            return [$this->crumb($place['group']), $this->crumb($place['label'])];
        }

        $action = in_array(end($parts), self::CRUD_ACTIONS, true) ? array_pop($parts) : null;
        $crumbs = [];
        foreach ($parts as $i => $part) {
            $prefix .= $part . '.';
            $place = Navigation::place($prefix . 'index', $user);
            if ($place && $crumbs === []) {
                $crumbs[] = $this->crumb($place['group']);
            }
            $label = $place['label'] ?? $this->label($part);
            if ($label !== null) {
                $here     = $i === count($parts) - 1 && ($action === null || $action === 'index');
                $crumbs[] = $this->crumb($here && $current ? $current : $label, $place ? $place['url'] : $this->safeRoute($prefix . 'index', $params) ?? $this->safeRoute(rtrim($prefix, '.'), $params));
            }
            // Trang con của một bản ghi: đợt đánh giá › tên đợt › tên người.
            if ($i < count($parts) - 1 && in_array($part, self::mainPageIsEdit(), true)) {
                $owner = $this->extractModelName(array_slice($params, 0, 1), config('breadcrumbs.model_name_attributes'));
                if ($owner !== null) {
                    $crumbs[] = $this->crumb($owner, $this->safeRoute($prefix . 'edit', $params));
                }
            }
        }

        if (in_array($action, self::MODEL_ACTIONS, true)) {
            $crumbs[] = $this->crumb($current ?? $this->extractModelName($params, config('breadcrumbs.model_name_attributes')) ?? 'Chi tiết',
                $action === 'show' ? null : $this->safeRoute($prefix . 'show', $params));
        }
        if ($action !== null && ! ($action === 'edit' && in_array(end($parts), self::mainPageIsEdit(), true)) && ($label = config("breadcrumbs.segments.{$action}")) !== null) {
            $crumbs[] = $this->crumb($action === 'create' && $current ? $current : $label);
        }

        return $crumbs;
    }

    /** @return list<string> */
    private static function mainPageIsEdit(): array
    {
        return config('breadcrumbs.main_page_is_edit', []);
    }

    private function label(string $segment): ?string
    {
        $labels = config('breadcrumbs.segments');

        return array_key_exists($segment, $labels) ? $labels[$segment] : Str::title(str_replace(['-', '_'], ' ', $segment));
    }

    private function crumb(string|Htmlable $label, ?string $url = null): array
    {
        return ['label' => $label, 'url' => $url, 'active' => false];
    }

    private function safeRoute(string $name, array $currentParams): ?string
    {
        try {
            $routeObj = Route::getRoutes()->getByName($name);
            if (! $routeObj) {
                return null;
            }
            if (! $this->mayOpen($routeObj)) {
                return null; // chỉ hiện tên, không dẫn tới trang sẽ báo 403
            }
            // Only pass params the target route actually declares, avoiding extra query-string pollution
            $needed = array_intersect_key($currentParams, array_flip($routeObj->parameterNames()));
            return route($name, $needed);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Theo các quyền "can:..." khai ở route. Không dùng can(): bị từ chối thì ghi vào nhật ký như một lần thử mở. */
    private function mayOpen(\Illuminate\Routing\Route $route): bool
    {
        $user = request()->user();
        if ($user === null || $user->hasRole('super-admin')) {
            return true;
        }
        $needs = preg_filter('/^can:([^,]+)$/', '$1', array_filter($route->gatherMiddleware(), is_string(...)));

        return collect($needs)->every(fn (string $permission) => $user->checkPermissionTo($permission));
    }

    private function extractModelName(array $params, array $attrs): ?string
    {
        foreach (array_reverse($params) as $param) {
            if (! is_object($param)) {
                continue;
            }
            foreach ($attrs as $attr) {
                $value = $param->{$attr} ?? null;
                if ($value) {
                    return (string) $value;
                }
            }
        }

        return null;
    }
}
