<div @class(['employee-intake-account', 'employee-intake-account-with-login' => $canUploadPhoto && $canCreateLogin])>
    @if($canUploadPhoto)
        <div class="employee-intake-photo">
            <input class="employee-sr-only" id="employee-photo" type="file" name="employee_photo" accept="image/jpeg,image/png,image/webp" aria-describedby="employee-photo-help">
            <label class="employee-intake-photo-placeholder" for="employee-photo">
                <svg class="kp-ui-icon" aria-hidden="true"><use href="#kp-ico-users"/></svg>
                <img id="employee-photo-preview" alt="" hidden>
                <strong>{{ $t('Upload Photo','رفع الصورة') }}</strong>
                <small id="employee-photo-help">{{ $t('JPG, PNG, WebP (max 10 MB)','JPG، PNG، WebP (حتى 10 ميغابايت)') }}</small>
            </label>
        </div>
    @endif
    @if($canCreateLogin)
        <section class="employee-intake-login" aria-labelledby="employee-login-heading">
            <h3 id="employee-login-heading">{{ $t('Employee Login (Optional)','حساب دخول الموظف (اختياري)') }}</h3>
            <div class="form-field employee-intake-user-type">
                <label for="employee-user-type">{{ $t('User Type','نوع المستخدم') }}</label>
                <select id="employee-user-type" name="login_role_id">
                    <option value="">{{ $t('Staff without department access','موظف بدون صلاحيات الأقسام') }}</option>
                    @foreach($employeeAccessRoles as $role)
                        <option value="{{ $role->id }}" @selected((string) old('login_role_id') === (string) $role->id)>{{ (\App\Support\Crm::ar() ? $role->name_ar : $role->name) ?: $role->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-field">
                <label for="employee-username">{{ $t('Username','اسم المستخدم') }}</label>
                <input id="employee-username" name="login_username" maxlength="60" value="{{ old('login_username') }}" autocomplete="off">
            </div>
            @foreach([
                ['employee-password','password',$t('Password','كلمة المرور'),$t('Show password','إظهار كلمة المرور')],
                ['employee-password-confirmation','password_confirmation',$t('Confirm Password','تأكيد كلمة المرور'),$t('Show password confirmation','إظهار تأكيد كلمة المرور')],
            ] as [$passwordId,$passwordName,$passwordLabel,$toggleLabel])
                <div class="form-field">
                    <label for="{{ $passwordId }}">{{ $passwordLabel }}</label>
                    <div class="employee-intake-password">
                        <input id="{{ $passwordId }}" type="password" name="{{ $passwordName }}" autocomplete="new-password">
                        <button type="button" class="employee-intake-password-toggle" aria-controls="{{ $passwordId }}" aria-label="{{ $toggleLabel }}" title="{{ $toggleLabel }}" aria-pressed="false" hidden>
                            <svg class="kp-ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>
            @endforeach
        </section>
    @endif
</div>
