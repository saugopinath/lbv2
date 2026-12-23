<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'mobile_no' => 'required|regex:/[0-9]{10}/|digits:10',
            'password' => 'required',
        ];

        if (config('auth.captcha_enabled')) {
            $rules['captcha'] = 'required|captcha';
        }

        if (config('auth.otp_totp_enabled')) {
            $rules['otp_totp_type'] = 'required|in:12,13';
        }

        return $rules;
    }
    public function messages()
    {

        return [
            'mobile_no.required' => __('messages.mobilerequired'),
            'mobile_no.regex' => __('messages.invalidMobile'),
            'mobile_no.digits' => __('messages.mobile10digit'),
            'password.required' => __('messages.Passwordrequired'),
            'captcha.required' => __('messages.Captcharequired'),
            'captcha.captcha' => __('messages.invalidCaptcha'),
            'otp_totp_type.required' => __('messages.otp_totp_type_Required'),
            'otp_totp_type.in' => __('messages.otp_totp_type_Invalid'),
        ];
    }
}
