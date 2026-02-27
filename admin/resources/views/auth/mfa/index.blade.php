@extends('dashboard.authBase')

@section('content')
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card-group">
                    <div id="mfaMain" class="card p-4">
                        <mfa-main-component
                                trans_title="{{ __('Multiple-Factor Authentication') }}"
                                trans_desc_1="{{ __('Your account is protected with multiple-factor authentication.') }}"
                                trans_desc_2_sms="{{ __('We\'ve sent you a text message to your mobile') }}"
                                trans_desc_2_email="{{ __('We\'ve sent you a message to your email') }}"
                                trans_desc_3="{{ __('Please enter the code below.') }}"
                                trans_verify="{{ __('Verify') }}"
                                trans_resend="{{ __('Resend Code') }}"
                                trans_resend_limit="{{ __('You\'ve reached the maximum resend code limit. Please try again later.') }}"
                                trans_resend_count="{{ __('Resend code in :seconds second') }}"
                                trans_loading="{{ __('Loading') }}"
                                trans_verifying="{{ __('Verifying') }}"
                                trans_redirecting="{{ __('Redirecting') }}"
                                trans_redirect="{{ __('Redirecting, please wait...') }}"
                                trans_system_error="{{ __('Unable to load Multiple-Factor Authentication. Please contact administrator.') }}"
                                trans_try_again="{{ __('Please try again in') }}"
                                trans_hour="{{ __('hour') }}"
                                trans_hours="{{ __('hours') }}"
                                trans_minute="{{ __('minute') }}"
                                trans_minutes="{{ __('minutes') }}"
                                trans_second="{{ __('second') }}"
                                trans_seconds="{{ __('seconds') }}"
                                trans_unauthorized="{{ __('Unauthorized. Please contact administrator.') }}"
                        />
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('css')
    <link href="{{ asset('css/auth/mfa/index.css') }}" rel="stylesheet">
@endsection

@push('scripts')
    <script src="https://code.jquery.com/jquery-3.0.0.min.js" crossorigin="anonymous"></script>
    <script src="{{ asset('js/auth/mfa/index.js') }}"></script>
@endpush