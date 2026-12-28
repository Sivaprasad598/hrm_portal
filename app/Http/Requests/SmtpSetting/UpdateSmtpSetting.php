<?php

namespace App\Http\Requests\SmtpSetting;

use App\Http\Requests\CoreRequest;

class UpdateSmtpSetting extends CoreRequest
{

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'mail_driver' => 'required',
            'mail_host' => 'required',
            'mail_port' => 'required',
            'mail_username' => 'required',
            'mail_password' => 'required_if:mail_driver,smtp',
            'mail_from_name' => 'required',
            'mail_from_email' => 'required|email:rfc,strict',
            'mail_encryption' => 'required',
            // Microsoft 365 with OAuth 2.0 (the secret is checked when the connection is tested)
            'ms_tenant_id' => ['nullable', 'required_if:mail_driver,microsoft', 'string', 'max:100', 'regex:/^[A-Za-z0-9.-]+$/'],
            'ms_client_id' => ['nullable', 'required_if:mail_driver,microsoft', 'uuid'],
            'ms_client_secret' => ['nullable', 'string', 'max:500'],
            'mail_oauth_scope' => ['nullable', 'required_if:mail_driver,microsoft', 'url', 'max:191'],
        ];
    }

    public function attributes()
    {
        return [
            'ms_tenant_id' => __('Tenant ID'),
            'ms_client_id' => __('Client ID'),
            'mail_oauth_scope' => __('OAuth scope'),
        ];
    }

}
