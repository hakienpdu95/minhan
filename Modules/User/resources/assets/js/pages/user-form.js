const LEVEL_META = Object.freeze({
    'Full':    { cls: 'badge badge-xs badge-success',                      desc: 'Toàn quyền' },
    'View':    { cls: 'badge badge-xs badge-ghost',                        desc: 'Chỉ xem' },
    'Limited': { cls: 'badge badge-xs badge-warning',                      desc: 'Giới hạn phạm vi' },
});

const ALL_PRESETS = Object.freeze([
    { role: 'individual',      label: 'Cá nhân',                    icon: '🙋' },
    { role: 'org_manager',     label: 'Quản lý đơn vị',              icon: '🏢' },
    { role: 'training_center', label: 'Cơ sở đào tạo',               icon: '🎓' },
    { role: 'assessor',        label: 'Chuyên gia/Đánh giá viên',    icon: '📋' },
    { role: 'business_admin',  label: 'Quản trị nghiệp vụ', icon: '👔' },
    { role: 'system_admin',    label: 'Quản trị hệ thống',           icon: '🛡️' },
    { role: 'regulator',       label: 'Cơ quan quản lý',             icon: '👁️' },
    { role: 'ward_officer',     label: '',                             icon: '🏘️' },
    { role: 'zone_manager',     label: 'Ban quản lý KCN',             icon: '🏭' },
    { role: 'labor_department', label: '',                             icon: '🏛️' },
    { role: 'ai_agent',        label: 'Dịch vụ AI',                  icon: '🤖' },
]);

/** Độ dài tối thiểu do máy chủ quyết định, trang đặt lại khi mở. */
let minPassword = 8;

/** Nhãn để trống thì lấy tên vai trò do máy chủ đặt theo nơi triển khai. */
const _presetsFor = (roles) => ALL_PRESETS.flatMap(p => {
    const role = roles.find(r => r.value === p.role);
    return role ? [{ ...p, label: p.label || role.label }] : [];
});

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

const PW_LEVELS = Object.freeze([
    { label: '',           barCls: 'progress-base-300', textCls: 'text-base-content/30', pct: 0   },
    { label: 'Yếu',        barCls: 'progress-error',    textCls: 'text-error',            pct: 20  },
    { label: 'Trung bình', barCls: 'progress-warning',  textCls: 'text-warning',          pct: 40  },
    { label: 'Tốt',        barCls: 'progress-info',     textCls: 'text-info',             pct: 65  },
    { label: 'Mạnh',       barCls: 'progress-success',  textCls: 'text-success',          pct: 85  },
    { label: 'Rất mạnh',   barCls: 'progress-success',  textCls: 'text-success',          pct: 100 },
]);

function _genPassword() {
    const chars = {
        upper:   'ABCDEFGHJKMNPQRSTUVWXYZ',
        lower:   'abcdefghjkmnpqrstuvwxyz',
        digits:  '23456789',
        special: '!@#$%&*',
    };
    const all = Object.values(chars).join('');
    let   pwd = Object.values(chars).map(s => s[Math.floor(Math.random() * s.length)]).join('');
    for (let i = 4; i < 14; i++) pwd += all[Math.floor(Math.random() * all.length)];
    return pwd.split('').sort(() => .5 - Math.random()).join('');
}

function _pwChecks(pw) {
    return {
        length:  pw.length >= minPassword,
        upper:   /[A-Z]/.test(pw),
        lower:   /[a-z]/.test(pw),
        number:  /[0-9]/.test(pw),
        special: /[^A-Za-z0-9]/.test(pw),
    };
}

function _strength(pw) {
    const c     = _pwChecks(pw);
    const score = [c.length, c.upper && c.lower, c.number, c.special, pw.length >= 12].filter(Boolean).length;
    return PW_LEVELS[Math.min(score, 5)];
}

function _isCombinable(roles, role) {
    return !!roles.find(r => r.value === role)?.combinable;
}

/** Vai chính và các vai kiêm thêm đang có hiệu lực. */
function _heldRoles(roles, role, extra) {
    return role ? [role, ...(_isCombinable(roles, role) ? extra.filter(r => r !== role) : [])] : [];
}

function _buildMatrix(matrix, held) {
    return Object.values(matrix)
        .filter(p => p.roles.some(r => held.includes(r)))
        .map(p => {
            const meta = LEVEL_META[p.level] ?? { cls: 'badge badge-xs badge-ghost', desc: '' };
            return { module: p.group, level: p.level, badgeClass: meta.cls, desc: p.label };
        });
}

function _avatarUrl(name) {
    return name.trim()
        ? 'https://api.dicebear.com/9.x/initials/svg?seed='
            + encodeURIComponent(name.trim())
            + '&backgroundColor=6366f1&fontFamily=Arial&fontSize=40&fontWeight=700'
        : '';
}

function _syncPasswordInputs(pw) {
    for (const id of ['password-input', 'password-confirm-input']) {
        const el = document.getElementById(id);
        if (el) el.value = pw;
    }
}

function _requiresOrg(roles, role) {
    const found = roles.find(r => r.value === role);
    return found ? !!found.requiresOrg : false;
}

function _moduleList(roles, held) {
    return [...new Set(roles.filter(r => held.includes(r.value)).flatMap(r => r.modules ?? []))];
}

function _setupOrgTs(selector, orgs, initial, onChange) {
    return new window.TomSelect(selector, {
        dropdownParent: 'body',
        placeholder:    'Chọn tổ chức...',
        maxOptions:     null,
        searchField:    ['text'],
        options:        orgs.map(o => ({ value: String(o.id), text: o.name })),
        items:          initial ? [String(initial)] : [],
        render: { no_results: () => '<div class="p-3 text-sm opacity-50">Không tìm thấy</div>' },
        onChange,
    });
}

function _setupRoleTs(selector, roles, initial, onChange) {
    return new window.TomSelect(selector, {
        dropdownParent: 'body',
        placeholder:    'Chọn vai trò...',
        searchField:    ['text'],
        options:        roles.map(r => ({ value: r.value, text: r.label })),
        items:          initial ? [initial] : [],
        render: { no_results: () => '<div class="p-3 text-sm opacity-50">Không tìm thấy</div>' },
        onChange,
    });
}

function _setupPositionTs(selector, positions, onChange) {
    return new window.TomSelect(selector, {
        dropdownParent: 'body',
        placeholder:    'Chọn vị trí công việc...',
        maxOptions:     null,
        searchField:    ['text'],
        options:        [],
        render: { no_results: () => '<div class="p-3 text-sm opacity-50">Không tìm thấy</div>' },
        onChange,
    });
}

function _refreshPositionOptions(inst, positions, orgId, desired) {
    if (!inst) return;
    const want = desired !== undefined ? desired : inst.getValue();
    inst.clearOptions();
    positions
        .filter(p => String(p.organization_id) === String(orgId) || p.organization_id === null)
        .forEach(p => inst.addOption({ value: String(p.id), text: p.name }));
    if (want && positions.some(p => String(p.id) === String(want) && (String(p.organization_id) === String(orgId) || p.organization_id === null))) {
        inst.setValue(String(want), true);
    } else {
        inst.clear(true);
    }
}

function _setupOrgRoleTs(selector, orgRoles, initial, onChange) {
    return new window.TomSelect(selector, {
        dropdownParent: 'body',
        placeholder:    'Chọn cấp bậc...',
        searchField:    ['text'],
        options:        orgRoles.map(r => ({ value: r.value, text: r.label })),
        items:          initial ? [initial] : [],
        render: { no_results: () => '<div class="p-3 text-sm opacity-50">Không tìm thấy</div>' },
        onChange,
    });
}

document.addEventListener('alpine:init', () => {

    Alpine.data('createUserPage', (sd) => {
        const { organizations, roles, orgRoles, matrix, jobPositions } = sd;
        minPassword = sd.minPassword || 8;
        const filteredPresets = _presetsFor(roles);
        let roleTsInst = null;
        let orgRoleTsInst = null;
        let positionTsInst = null;

        return {
            name:             sd.oldName  || '',
            email:            sd.oldEmail || '',
            password:         '',
            pwConfirm:        '',
            showPw:           false,
            sendWelcomeEmail: false,
            avatarUrl:        '',
            selectedOrg:      sd.oldOrg  || '',
            selectedOrgRole:  sd.oldOrgRole || '',
            department:       sd.oldDepartment || '',
            selectedRole:     sd.oldRole || '',
            selectedRoleLabel:'',
            extraRoles:       sd.extraRoles || [],
            rolePresets:      filteredPresets,

            touched: {
                name:            !!sd.hasErrors,
                email:           !!sd.hasErrors,
                password:        !!sd.hasErrors,
                organization_id: !!sd.hasErrors,
                system_role:     !!sd.hasErrors,
            },
            attempted: !!sd.hasErrors,

            get orgRequired() { return _requiresOrg(roles, this.selectedRole); },

            get errors() {
                return {
                    name: !this.name.trim()             ? 'Họ và tên là bắt buộc'
                        : this.name.trim().length < 2   ? 'Tên phải có ít nhất 2 ký tự' : null,
                    email: !this.email.trim()           ? 'Email là bắt buộc'
                        : !EMAIL_RE.test(this.email)    ? 'Địa chỉ email không hợp lệ' : null,
                    password: !this.password            ? 'Mật khẩu là bắt buộc'
                        : this.password.length < minPassword ? `Tối thiểu ${minPassword} ký tự`
                        : !/[A-Z]/.test(this.password)  ? 'Cần ít nhất 1 chữ HOA'
                        : !/[a-z]/.test(this.password)  ? 'Cần ít nhất 1 chữ thường'
                        : !/[0-9]/.test(this.password)  ? 'Cần ít nhất 1 chữ số' : null,
                    organization_id: (this.orgRequired && !this.selectedOrg) ? 'Vui lòng chọn tổ chức' : null,
                    system_role:     !this.selectedRole ? 'Vui lòng chọn vai trò'  : null,
                };
            },
            get isValid() {
                const e = this.errors;
                return !e.name && !e.email && !e.password && !e.organization_id && !e.system_role;
            },
            get pwChecks()       { return _pwChecks(this.password); },
            get strength()       { return _strength(this.password); },
            get canCombine()     { return _isCombinable(roles, this.selectedRole); },
            get heldRoles()      { return _heldRoles(roles, this.selectedRole, this.extraRoles); },
            get currentMatrix()  { return _buildMatrix(matrix, this.heldRoles); },
            get sidebarModules() { return _moduleList(roles, this.heldRoles); },

            touch(field)  { this.touched[field] = true; },
            showErr(field) {
                return (this.touched[field] || this.attempted) && !!this.errors[field];
            },
            showOk(field) {
                const val = { name: this.name, email: this.email, password: this.password,
                              organization_id: this.selectedOrg, system_role: this.selectedRole }[field] || '';
                return this.touched[field] && !this.errors[field] && !!String(val).trim();
            },
            fieldCls(field) {
                return { 'input-error': this.showErr(field), 'input-success': this.showOk(field) };
            },

            handleSubmit(e) {
                this.attempted = true;
                Object.keys(this.touched).forEach(k => { this.touched[k] = true; });
                if (!this.isValid) {
                    e.preventDefault();
                    this.$nextTick(() => {
                        (document.querySelector('.input-error, .select-error')
                            || document.getElementById('submit-bar'))
                            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    });
                }
            },

            updateAvatar() { this.avatarUrl = _avatarUrl(this.name); },

            generatePassword() {
                const pwd = _genPassword();
                this.password = this.pwConfirm = pwd;
                this.showPw   = true;
                this.touched.password = true;
                _syncPasswordInputs(pwd);
            },

            selectPreset(role) {
                this.selectedRole = role;
                this.touched.system_role = true;
                const found = roles.find(r => r.value === role);
                this.selectedRoleLabel = found?.label ?? '';
                roleTsInst?.setValue(role, false);
                if (!_requiresOrg(roles, role)) {
                    this.selectedOrg = '';
                    this.selectedOrgRole = '';
                    this.department = '';
                    positionTsInst?.clear();
                }
            },

            init() {
                if (sd.oldRole) {
                    const found = roles.find(r => r.value === sd.oldRole);
                    if (found) this.selectedRoleLabel = found.label;
                }
                if (this.name) this.updateAvatar();
                this.$nextTick(() => this._setup());
            },

            _setup() {
                _setupOrgTs('#org-select', organizations, sd.oldOrg, val => {
                    this.selectedOrg = val || '';
                    this.touched.organization_id = true;
                    _refreshPositionOptions(positionTsInst, jobPositions, val);
                });
                orgRoleTsInst = _setupOrgRoleTs('#org-role-select', orgRoles, sd.oldOrgRole, val => {
                    this.selectedOrgRole = val || '';
                });
                positionTsInst = _setupPositionTs('#position-select', jobPositions, () => {});
                if (sd.oldOrg) _refreshPositionOptions(positionTsInst, jobPositions, sd.oldOrg, sd.oldPosition);
                roleTsInst = _setupRoleTs('#role-select', roles, sd.oldRole, val => {
                    this.selectedRole = val || '';
                    this.touched.system_role = true;
                    const found = roles.find(r => r.value === val);
                    this.selectedRoleLabel = found?.label ?? '';
                    if (!_requiresOrg(roles, val)) {
                        this.selectedOrg = '';
                        this.selectedOrgRole = '';
                        this.department = '';
                        document.getElementById('org-select')?.tomselect?.clear();
                        orgRoleTsInst?.clear();
                        positionTsInst?.clear();
                    }
                });
            },
        };
    });

    Alpine.data('editUserPage', (sd) => {
        const { organizations, roles, orgRoles, matrix, jobPositions } = sd;
        minPassword = sd.minPassword || 8;
        const filteredPresets = _presetsFor(roles);
        let roleTsInst = null;
        let orgRoleTsInst = null;
        let positionTsInst = null;

        return {
            password:          '',
            pwConfirm:         '',
            showPw:            false,
            selectedOrg:       sd.oldOrg || '',
            selectedOrgRole:   sd.oldOrgRole || '',
            selectedRole:      sd.oldRole || '',
            selectedRoleLabel: '',
            extraRoles:        sd.extraRoles || [],
            rolePresets:       filteredPresets,

            get orgRequired() { return _requiresOrg(roles, this.selectedRole); },
            get pwChecks()       { return _pwChecks(this.password); },
            get strength()       { return _strength(this.password); },
            get canCombine()     { return _isCombinable(roles, this.selectedRole); },
            get heldRoles()      { return _heldRoles(roles, this.selectedRole, this.extraRoles); },
            get currentMatrix()  { return _buildMatrix(matrix, this.heldRoles); },
            get sidebarModules() { return _moduleList(roles, this.heldRoles); },

            generatePassword() {
                const pwd = _genPassword();
                this.password = this.pwConfirm = pwd;
                this.showPw   = true;
                _syncPasswordInputs(pwd);
            },

            selectPreset(role) {
                this.selectedRole = role;
                const found = roles.find(r => r.value === role);
                this.selectedRoleLabel = found?.label ?? '';
                roleTsInst?.setValue(role, false);
            },

            init() {
                if (sd.oldRole) {
                    const found = roles.find(r => r.value === sd.oldRole);
                    if (found) this.selectedRoleLabel = found.label;
                }
                this.$nextTick(() => this._setup());
            },

            _setup() {
                _setupOrgTs('#org-select', organizations, sd.oldOrg, val => {
                    this.selectedOrg = val || '';
                    _refreshPositionOptions(positionTsInst, jobPositions, val);
                });
                orgRoleTsInst = _setupOrgRoleTs('#org-role-select', orgRoles, sd.oldOrgRole, val => {
                    this.selectedOrgRole = val || '';
                });
                positionTsInst = _setupPositionTs('#position-select', jobPositions, () => {});
                if (sd.oldOrg) _refreshPositionOptions(positionTsInst, jobPositions, sd.oldOrg, sd.oldPosition);
                roleTsInst = _setupRoleTs('#role-select', roles, sd.oldRole, val => {
                    this.selectedRole = val || '';
                    const found = roles.find(r => r.value === val);
                    this.selectedRoleLabel = found?.label ?? '';
                    if (!_requiresOrg(roles, val)) {
                        this.selectedOrg = '';
                        this.selectedOrgRole = '';
                        document.getElementById('org-select')?.tomselect?.clear();
                        orgRoleTsInst?.clear();
                        positionTsInst?.clear();
                    }
                });
            },
        };
    });

});
