{{-- Kiêm thêm vai trong cùng đơn vị. Tham số: roles (vai được gán), extraRoles (vai phụ đang có). --}}
@php($checkedRoles = (array) old('extra_roles', $errors->any() ? [] : $extraRoles))
<fieldset class="mb-5" x-show="canCombine" x-transition>
    <legend class="text-sm font-medium mb-1">Kiêm thêm vai trò</legend>
    <p class="text-xs text-base-content/70 mb-2">Có đủ quyền của mọi vai được chọn, trong cùng tổ chức. Người kiêm nhiều vai vẫn không được tự xác minh minh chứng hay tự duyệt việc mình lập.</p>
    <div class="flex flex-wrap gap-x-5 gap-y-2">
        @foreach ($roles as $role)
        @if ($role['combinable'])
        <label class="flex items-center gap-2 text-sm cursor-pointer" x-show="selectedRole !== '{{ $role['value'] }}'">
            <input type="checkbox" name="extra_roles[]" value="{{ $role['value'] }}" class="checkbox checkbox-sm" @checked(in_array($role['value'], $checkedRoles, true))
                   x-model="extraRoles" :disabled="! canCombine || selectedRole === '{{ $role['value'] }}'">
            {{ $role['label'] }}
        </label>
        @endif
        @endforeach
    </div>
    @foreach (['extra_roles', 'extra_roles.*'] as $key)@error($key)<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror @endforeach
</fieldset>
<p class="text-xs text-base-content/70 mb-5" x-show="selectedRole && ! canCombine" x-transition>Vai này dùng riêng, không kiêm thêm vai khác.</p>
