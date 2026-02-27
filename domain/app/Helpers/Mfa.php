<?php

namespace Helpers;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use \Exception;
use Twilio\Rest\Client;

class Mfa
{
    /**
     * Twilio Client
     *
     * @var null|Client
     */
    private $client = null;

    /**
     * Send code to sms or email
     *
     * @var string
     */
    protected $sendTo = '';

    /**
     * Verification channel
     *
     * @var string
     */
    protected $channel = 'sms';

    /**
     * Verification code
     *
     * @var string
     */
    protected $code = '';

    /**
     * Error message
     *
     * @var string
     */
    protected $message = '';

    /**
     * Transaction made to Twilio
     *
     * @var bool
     */
    protected $attempt = false;

    /**
     * Twilio has locked because of max attempts or requests
     *
     * @var bool
     */
    protected $lock = false;

    /**
     * Connect to Twilio
     */
    public function __construct()
    {
        try {
            $this->client = new Client(env('TWILIO_SID'), env('TWILIO_TOKEN'));
        } catch (Exception $e) {
            Log::error('[MFA Connect Twilio Error]: ' . $e->getMessage());
        }
    }

    /**
     * Set channel
     *
     * @param string $channel
     *
     * @return $this
     */
    public function channel($channel)
    {
        $this->channel = $channel;

        return $this;
    }

    /**
     * Set destination of request
     *
     * @param string $sendTo
     *
     * @return $this
     */
    public function sendTo($sendTo)
    {
        $this->sendTo = $sendTo;

        return $this;
    }

    /**
     * Set code for verification
     *
     * @param string $code
     *
     * @return $this
     */
    public function code($code)
    {
        $this->code = $code;

        return $this;
    }

    /**
     * Send request
     *
     * @return bool
     */
    public function send()
    {
        if ($this->channel == '') {
            $this->message = __('mfa.no_channel');

            return false;
        }

        if (!in_array($this->channel, ['sms', 'email'])) {
            $this->message = __('mfa.invalid_channel');

            return false;
        }

        if ($this->sendTo == '') {
            $this->message = __('mfa.no_target');

            return false;
        }

        if ($this->client) {
            try {
                $verification = $this->client->verify->v2->services(env('TWILIO_VERIFY_SERVICE_SID'))
                    ->verifications
                    ->create($this->sendTo, $this->channel);

                $this->attempt = true;

                if ($verification->status != 'pending') {
                    if ($this->channel == 'email') {
                        $this->message = __('mfa.email_failed_request');
                    } else {
                        $this->message = __('mfa.sms_failed_request');
                    }

                    return false;
                }

                return true;

            } catch (Exception $e) {
                Log::error('[MFA Send Twilio Error]: ' . $e->getMessage());

                if (preg_match('/Too many requests/', $e->getMessage())) {
                    $this->message = __('mfa.max_requests');

                    $this->lock = true;

                    return false;
                }

                if (preg_match('/Max send attempts reached/', $e->getMessage())) {
                    $this->message = __('mfa.max_attempts');

                    $this->lock = true;

                    return false;
                }

                $this->message = __('mfa.failed_generate');

                return false;
            }
        }

        $this->message = __('mfa.no_client');

        return false;
    }

    /**
     * Verify code
     *
     * @return bool
     */
    public function verify()
    {
        if ($this->channel == '') {
            $this->message = __('mfa.no_channel');

            return false;
        }

        if (!in_array($this->channel, ['sms', 'email'])) {
            $this->message = __('mfa.invalid_channel');

            return false;
        }

        if ($this->sendTo == '') {
            $this->message = __('mfa.no_target');

            return false;
        }

        if ($this->code == '') {
            $this->message = __('mfa.no_code');

            return false;
        }

        if ($this->client) {
            try {
                $verification = $this->client->verify->v2->services(env('TWILIO_VERIFY_SERVICE_SID'))
                    ->verificationChecks
                    ->create([
                        'to' => $this->sendTo,
                        'code' => $this->code
                    ]);

                $this->attempt = true;

                $invalid = false;
                if ($verification->valid == false) {
                    $invalid = true;
                } else {
                    if ($verification->status != 'approved') {
                        $invalid = true;
                    }
                }

                if ($invalid) {
                    if ($this->channel == 'email') {
                        $this->message = __('mfa.email_invalid_code');
                    } else {
                        $this->message = __('mfa.sms_invalid_code');
                    }

                    return false;
                }

                return true;

            } catch (Exception $e) {
                Log::error('[MFA Verify Twilio Error]: ' . $e->getMessage());

                if (preg_match('/VerificationCheck was not found/', $e->getMessage())) {
                    $this->attempt = true;

                    if ($this->channel == 'email') {
                        $this->message = __('mfa.email_code_not_found');
                    } else {
                        $this->message = __('mfa.sms_code_not_found');
                    }

                    return false;
                }

                if (preg_match('/Max check attempts reached/', $e->getMessage())) {
                    $this->lock = true;

                    if ($this->channel == 'email') {
                        $this->message = __('mfa.email_max_attempts');
                    } else {
                        $this->message = __('mfa.sms_max_attempts');
                    }

                    return false;
                }

                if (preg_match('/Unable to create record: Invalid parameter: Code/', $e->getMessage())) {
                    $this->attempt = true;

                    if ($this->channel == 'email') {
                        $this->message = __('mfa.email_invalid_code');
                    } else {
                        $this->message = __('mfa.sms_invalid_code');
                    }

                    return false;
                }

                $this->message = __('mfa.failed_verify_code');

                return false;
            }
        }

        $this->message = __('mfa.no_client');

        return false;
    }

    /**
     * Get error message
     *
     * @return string
     */
    public function getMessage()
    {
        return $this->message;
    }

    /**
     * Check if transaction has attempt
     *
     * @return bool
     */
    public function hasAttempt()
    {
        return $this->attempt;
    }

    /**
     * Check if Twilio has locked authentication to mobile or email
     *
     * @return bool
     */
    public function isLock()
    {
        return $this->lock;
    }

    /**
     * Get destination value in mask
     *
     * @return string
     */
    public function maskSendTo()
    {
        if (!empty($this->sendTo)) {
            if ($this->channel == 'sms') {
                return Mfa::maskMobile($this->sendTo);
            } else if ($this->channel == 'email') {
                return Mfa::maskEmail($this->sendTo);
            }

            return Mfa::maskStr($this->sendTo);
        }

        return '';
    }

    /**
     * Mask string
     *
     * @param string $str
     *
     * @return string
     */
    public static function maskStr($str)
    {
        $strMask = Str::substr($str, 0, 4);
        for ($i = 4; $i < Str::length($str); $i++) {
            $strMask .= '*';
        }

        return $strMask;
    }

    /**
     * Mask mobile number
     *
     * @param string $mobile
     *
     * @return string
     */
    public static function maskMobile($mobile)
    {
        $mobileMask = Str::substr($mobile, 0, 4);
        for ($i = 4; $i < (Str::length($mobile) - 4); $i++) {
            $mobileMask .= '*';
        }
        $mobileMask .= Str::substr($mobile, -4);

        return $mobileMask;
    }

    /**
     * Mask email address
     *
     * @param string $email
     *
     * @return string
     */
    public static function maskEmail($email)
    {
        $emailPart = explode('@', $email);

        $emailMask = Str::substr($emailPart[0], 0, 3);
        for ($i = 3; $i < Str::length($emailPart[0]); $i ++) {
            $emailMask .= '*';
        }

        $emailMask .= '@' . Str::substr($emailPart[1], 0, 3);
        for ($i = 3; $i < Str::length($emailPart[1]); $i ++) {
            $emailMask .= '*';
        }

        return $emailMask;
    }
}
