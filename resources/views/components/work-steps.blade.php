@props(['steps', 'label'])
{{-- Các bước của một việc: [tên, done|now|todo|fail, ghi chú]. --}}
<ol {{ $attributes->merge(['class' => 'grid grid-cols-2 gap-3 mt-4 text-sm ' . (count($steps) === 5 ? 'sm:grid-cols-5' : 'sm:grid-cols-4')]) }} aria-label="{{ $label }}">
    @foreach ($steps as [$name, $state, $note])
    <li class="border-t-4 pt-2 {{ ['done' => 'border-success', 'now' => 'border-warning', 'fail' => 'border-error', 'todo' => 'border-base-300'][$state] }}">
        <p class="font-semibold">{{ $loop->iteration }}. {{ $name }}</p>
        <p class="text-base-content/70">{{ $note }}</p>
    </li>
    @endforeach
</ol>
