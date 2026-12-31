<span class="badge badge-sm whitespace-nowrap {{ $request->status->badgeClass() }}">{{ $request->status->label() }}</span>
@if ($request->response_note)<p class="text-xs text-base-content/70 mt-1">{{ $request->response_note }}</p>@endif
@if ($request->closed_note)<p class="text-xs text-base-content/70 mt-1">Lý do hủy: {{ $request->closed_note }}</p>@endif
@if ($request->returned_reason && $request->status === \App\Enums\ExchangeStatus::Draft)<p class="text-xs text-base-content/70 mt-1">Bị trả lại: {{ $request->returned_reason }}</p>@endif
