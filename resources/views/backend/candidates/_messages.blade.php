@if (session('success'))<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>@endif
@if ($errors->any())
<div role="alert" class="alert alert-error py-3 px-4 mb-4 text-sm"><ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
