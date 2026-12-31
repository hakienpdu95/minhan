<?php

namespace Modules\ActivityLog\Core;

use App\Enums\AuditResult;
use App\Shared\Tenancy\TenantContext;
use App\Support\EmailMask;
use Modules\ActivityLog\Data\HttpSnapshotData;
use Modules\ActivityLog\Data\LogEntryData;
use Modules\ActivityLog\Enums\ActorType;
use Modules\ActivityLog\Enums\LogLevel;

final class LogEntryBuilder
{
    private const SENSITIVE = [
        'password', 'token', 'secret', 'token_encrypted',
        'api_key', 'credit_card', 'cvv', 'respondent_ip',
    ];

    public function build(
        string      $module,
        string      $action,
        mixed       $subject,
        array       $context,
        LogLevel    $level,
        ?string     $description,
        ?string     $purpose = null,
        AuditResult $result = AuditResult::Allowed,
    ): LogEntryData {
        return new LogEntryData(
            organizationId: $this->organizationId(),
            actorId:        $this->actorId(),
            actorType:      $this->actorType(),
            actorName:      $this->actorName(),
            actorIp:        $this->actorIp(),
            actingRole:     $this->actingRole(),
            module:         $module,
            action:         $action,
            level:          $level,
            subjectType:    $this->subjectType($subject),
            subjectId:      $this->subjectId($subject),
            subjectLabel:   $this->subjectLabel($subject),
            description:    $description ? mb_substr($description, 0, 500) : null,
            requestId:      mb_substr(mb_scrub((string) request()->header('X-Request-Id', (string) \Str::uuid())), 0, 36),
            sessionId:      $this->sessionId(),
            purpose:        $purpose === null ? null : mb_substr($purpose, 0, 255),
            result:         $result,
            context:        $this->sanitize($context),
            http:           app()->runningInConsole() ? null : HttpSnapshotData::fromRequest(request()),
            loggedAt:       new \DateTimeImmutable(),
        );
    }

    private function actingRole(): ?string
    {
        if (app()->runningInConsole() || !auth()->check()) {
            return null;
        }

        return auth()->user()->getRoleNames()->first();
    }

    private function organizationId(): ?string
    {
        return TenantContext::isSet() ? TenantContext::getOrganizationId() : null;
    }

    private function actorId(): ?string
    {
        return auth()->id();
    }

    private function actorType(): ActorType
    {
        if (app()->runningInConsole()) return ActorType::System;
        if (auth()->check())           return ActorType::User;
        if (request()->bearerToken())  return ActorType::ApiToken;
        return ActorType::Guest;
    }

    private function actorName(): string
    {
        if (app()->runningInConsole()) return 'system';
        $u = auth()->user();
        if ($u) return $u->name ?? EmailMask::of($u->email) ?? "User#{$u->id}";
        return 'guest';
    }

    private function actorIp(): ?string
    {
        if (app()->runningInConsole()) return null;
        return request()->ip() ?: null;
    }

    private function subjectType(mixed $s): ?string
    {
        return $s instanceof \Illuminate\Database\Eloquent\Model ? get_class($s) : null;
    }

    private function subjectId(mixed $s): ?string
    {
        return $s instanceof \Illuminate\Database\Eloquent\Model ? (string) $s->getKey() : null;
    }

    private function subjectLabel(mixed $s): ?string
    {
        if (!($s instanceof \Illuminate\Database\Eloquent\Model)) return null;

        if (method_exists($s, 'getActivityLabel')) {
            return mb_substr($s->getActivityLabel(), 0, 255);
        }

        $label = $s->name ?? $s->title ?? EmailMask::of($s->email ?? null) ?? "#{$s->getKey()}";
        return mb_substr((string) $label, 0, 255);
    }

    private function sessionId(): ?string
    {
        try {
            return session()->getId();
        } catch (\Throwable) {
            return null;
        }
    }

    private function sanitize(array $ctx): array
    {
        array_walk_recursive($ctx, function (&$v, $k) {
            if (in_array(strtolower((string) $k), self::SENSITIVE, true)) {
                $v = '[REDACTED]';
            } elseif (is_string($v) && str_contains(strtolower((string) $k), 'email')) {
                $v = EmailMask::of($v);
            }
        });
        return $ctx;
    }
}
