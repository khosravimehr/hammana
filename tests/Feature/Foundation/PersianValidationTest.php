<?php

namespace Tests\Feature\Foundation;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PersianValidationTest extends TestCase
{
    public function test_all_installed_laravel_validation_rules_have_persian_messages(): void
    {
        $rules = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        unset($rules['custom'], $rules['attributes']);
        foreach (Arr::dot($rules) as $key => $original) {
            $message = trans('validation.'.$key, [], 'fa');
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $message, $key);
        }
    }

    public function test_form_and_nested_errors_render_without_untranslated_keys(): void
    {
        $validator = Validator::make(['password' => 'abcdefgh', 'methods' => ['invalid'], 'amount' => 0], [
            'password' => ['confirmed', Password::min(8)->numbers()],
            'methods.*' => 'in:online,in_person',
            'amount' => 'integer|min:1',
            'user.first_name' => 'required',
            'document' => 'required|file',
            'form.extra_field' => 'required',
        ]);
        $errors = $validator->errors();
        $this->assertContains('رمز عبور و تکرار آن یکسان نیستند.', $errors->get('password'));
        $this->assertContains('رمز عبور باید حداقل یک رقم داشته باشد.', $errors->get('password'));
        $this->assertStringContainsString('روش مشاوره', $errors->first('methods.0'));
        $this->assertStringContainsString('مبلغ', $errors->first('amount'));
        $this->assertSame('تکمیل نام الزامی است.', $errors->first('user.first_name'));
        $this->assertSame('یک مدرک انتخاب کنید.', $errors->first('document'));
        $this->assertDoesNotMatchRegularExpression('/[A-Za-z]/', implode(' ', $errors->all()));
        $this->assertStringContainsString('خطای دیگر', (new ValidationException($validator))->getMessage());
    }
}
