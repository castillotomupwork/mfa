<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Helpers\Mfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\InteractsWithTime;
use Illuminate\Support\Str;

class MfaController extends Controller
{
    use InteractsWithTime;

    /**
     * Maximum attempts
     *
     * @var int
     */
    private $maxAttempts = 5;

    /**
     * Lock time in minutes
     *
     * @var int
     */
    private $decayMinutes = 10;

    /**
     * Check if operator successfully logged in
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * MFA landing page
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        if (Session::has('mfa_operator') || config('app.mfa') == 'off') {
            return redirect()->route('dashboard.homepage');
        }

        return view('auth.mfa.index');
    }

    /**
     * Send request to Twilio to send code to channel
     *
     * @param Request $request
     * @param Mfa $mfa
     *
     * @return \Illuminate\Http\Response|void
     */
    public function auth(Request $request, Mfa $mfa)
    {
        if (!$request->ajax()) {
            Auth::logout();

            return abort(403, 'Unauthorized action.');
        }

        if ($this->hasTooManyAttempts($request)) {
            return response([
                'error' => $this->getLockMessage(),
                'time' => $this->getLockTimer($request),
                'lock' => 1,
            ]);
        }

        if ($this->hasTooManyFailed($request)) {
            return response([
                'error' => $this->getFailedMessage(),
                'time' => $this->getLockTimer($request),
                'lock' => 2,
            ]);
        }

        $user = Auth::user();

        $meta = $user->metaMfaChannel;

        if (empty($meta)) {
            Auth::logout();

            return response([
                'error' => __('mfa.no_config'),
                'lock' => 3,
                'no_config' => 1,
                'logout' => 1,
            ]);
        }

        $channel = Str::lower($meta->value);

        $sendTo = '';
        if ($channel == 'sms') {
            $sendTo = $user->mobile;
        } else if ($channel == 'email') {
            $sendTo = $user->email;
        }

        $sent = $mfa
            ->channel($channel)
            ->sendTo($sendTo)
            ->send();

        if ($mfa->hasAttempt()) {
            $this->incrementAttempts($request);
        }

        if ($mfa->isLock()) {
            return response([
                'channel' => $channel,
                'error' => $mfa->getMessage(),
                'time' => $this->getLockTimer($request),
                'lock' => 4,
            ]);
        }

        if ($sent) {
            return response(['channel' => $channel, 'send_to' => $mfa->maskSendTo()]);
        }

        Auth::logout();

        return response(['channel' => $channel, 'error' => $mfa->getMessage(), 'logout' => 1]);
    }

    /**
     * Send code verification to Twilio
     *
     * @param Request $request
     * @param Mfa $mfa
     *
     * @return \Illuminate\Http\Response|void
     */
    public function verify(Request $request, Mfa $mfa)
    {
        if (!$request->ajax()) {
            Auth::logout();

            return abort(403, 'Unauthorized action.');
        }

        $user = Auth::user();

        $meta = $user->metaMfaChannel;

        if (empty($meta)) {
            Auth::logout();

            return response([
                'error' => __('mfa.no_config'),
                'lock' => 1,
                'no_config' => 1,
                'logout' => 1,
            ]);
        }

        $channel = Str::lower($meta->value);

        $sendTo = '';
        $message = __('mfa.enter_code');
        if ($channel == 'sms') {
            $message = __('mfa.sms_enter_code');
            $sendTo = $user->mobile;
        } else if ($channel == 'email') {
            $message = __('mfa.email_enter_code');
            $sendTo = $user->email;
        }

        $this->validate($request,
            ['code' => 'required'],
            ['code.required' => $message]
        );

        if ($this->hasTooManyAttempts($request)) {
            return response([
                'error' => $this->getLockMessage(),
                'time' => $this->getLockTimer($request),
                'lock' => 2,
            ]);
        }

        if ($this->hasTooManyFailed($request)) {
            return response([
                'error' => $this->getFailedMessage(),
                'time' => $this->getLockTimer($request),
                'lock' => 3,
            ]);
        }

        $approved = $mfa
            ->channel($channel)
            ->sendTo($sendTo)
            ->code($request->input('code'))
            ->verify();

        if ($mfa->hasAttempt()) {
            $this->incrementFailed($request);
        }

        if ($mfa->isLock()) {
            return response([
                'error' => $mfa->getMessage(),
                'time' => $this->getLockTimer($request),
                'lock' => 4,
            ]);
        }

        if ($approved) {
            $key = $this->key($request);

            $this->clearCache($key);

            Session::put('mfa_operator', Auth::user()->id);

            return response(['status' => 'approved']);
        }

        if ($this->hasTooManyFailed($request)) {
            return response([
                'error' => __('mfa.invalid_code'),
                'time' => $this->getLockTimer($request),
                'lock' => 5,
            ]);
        }

        Auth::logout();

        return response(['error' => $mfa->getMessage(), 'logout' => 1]);
    }

    /**
     * Check if attempts exceeds limit
     *
     * @param Request $request
     *
     * @return bool
     */
    private function hasTooManyAttempts(Request $request)
    {
        $key = $this->key($request);

        if ($this->attempts($key) >= $this->maxAttempts()) {
            return true;
        }

        return false;
    }

    /**
     * Check if failed exceeds limit
     *
     * @param Request $request
     *
     * @return bool
     */
    private function hasTooManyFailed(Request $request)
    {
        $key = $this->key($request);

        if ($this->failed($key) >= $this->maxAttempts()) {
            return true;
        }

        return false;
    }

    /**
     * Get Mfa lock message with countdown
     *
     * @return string
     */
    private function getLockMessage()
    {
        return __('mfa.throttle_requests');
    }

    /**
     * Get Mfa lock timer
     *
     * @param Request $request
     *
     * @return string
     */
    private function getLockTimer(Request $request)
    {
        $key = $this->key($request);

        $time = $this->availableIn($key);

        return $this->lockTimer($time);
    }

    /**
     * Get Mfa failed lock message with countdown
     *
     * @return string
     */
    private function getFailedMessage()
    {
        return __('mfa.throttle_failed');
    }

    /**
     * Add count to attempts
     *
     * @param Request $request
     *
     * @return void
     */
    private function incrementAttempts(Request $request)
    {
        $key = $this->key($request);

        $decaySeconds = $this->decayMinutes() * 60;

        $this->addAttempts($key, $this->attempts($key) + 1, $decaySeconds);

        $this->addTimer($key, $this->availableAt($decaySeconds), $decaySeconds);
    }

    /**
     * Add count to failed
     *
     * @param Request $request
     *
     * @return void
     */
    private function incrementFailed(Request $request)
    {
        $key = $this->key($request);

        $decaySeconds = $this->decayMinutes() * 60;

        $this->addFailed($key, $this->failed($key) + 1, $decaySeconds);

        $this->addTimer($key, $this->availableAt($decaySeconds), $decaySeconds);
    }

    /**
     * Get the key for the given request.
     *
     * @param Request $request
     *
     * @return string
     */
    private function key(Request $request)
    {
        $id = Auth::user()->id;

        return $request->ip() . '-' . $id;
    }

    /**
     * Get countdown message
     *
     * @param string $time
     * @param string $preMessage
     *
     * @return string
     */
    private function lockMessage($time, $preMessage)
    {
        $hours = 0;
        if (gmdate('G', $time) > 0) {
            $hours = gmdate('G', $time);
        }
        $minutes = 0;
        if (gmdate('i', $time) > 0) {
            $minutes = intval(gmdate('i', $time));
        }
        $seconds = 0;
        if (gmdate('s', $time) > 0) {
            $seconds = intval(gmdate('s', $time));
        }

        $message = $preMessage;
        if ($hours > 0) {
            $message .= ' ' . trans_choice('mfa.hours', $hours, ['hours' => $hours]);
        }
        if ($minutes > 0) {
            $message .= ' ' . trans_choice('mfa.minutes', $minutes, ['minutes' => $minutes]);
        }
        if ($seconds) {
            $message .= ' ' . trans_choice('mfa.seconds', $seconds, ['seconds' => $seconds]);
        }

        $message .= '.';

        return $message;
    }

    /**
     * Get countdown
     *
     * @param string $time
     *
     * @return string
     */
    private function lockTimer($time)
    {
        $hours = 0;
        if (gmdate('G', $time) > 0) {
            $hours = gmdate('G', $time);
        }
        $minutes = 0;
        if (gmdate('i', $time) > 0) {
            $minutes = intval(gmdate('i', $time));
        }
        $seconds = 0;
        if (gmdate('s', $time) > 0) {
            $seconds = intval(gmdate('s', $time));
        }

        return [
            's' => $seconds,
            'i' => $minutes,
            'h' => $hours,
        ];
    }

    /**
     * Remove Mfa stored cache
     *
     * @param string $key
     *
     * @return void
     */
    private function clearCache($key)
    {
        if (Cache::has($key. ':mfa')) {
            Cache::forget($key. ':mfa');
        }

        if (Cache::has($key. ':mfa-failed')) {
            Cache::forget($key. ':mfa-failed');
        }

        if (Cache::has($key. ':mfa-timer')) {
            Cache::forget($key. ':mfa-timer');
        }
    }

    /**
     * Store Mfa attempts to cache
     *
     * @param string $key
     * @param string $value
     * @param string $expires
     *
     * @return void
     */
    private function addAttempts($key, $value, $expires)
    {
        if (Cache::has($key . ':mfa')) {
            Cache::forget($key . ':mfa');
        }

        Cache::add($key . ':mfa', $value, $expires);
    }

    /**
     * Store Mfa failed to cache
     *
     * @param string $key
     * @param string $value
     * @param string $expires
     *
     * @return void
     */
    private function addFailed($key, $value, $expires)
    {
        if (Cache::has($key . ':mfa-failed')) {
            Cache::forget($key . ':mfa-failed');
        }

        Cache::add($key . ':mfa-failed', $value, $expires);
    }

    /**
     * Store Mfa timer to cache
     *
     * @param string $key
     * @param string $value
     * @param string $expires
     *
     * @return void
     */
    private function addTimer($key, $value, $expires)
    {
        if (Cache::has($key . ':mfa-timer')) {
            Cache::forget($key . ':mfa-timer');
        }

        Cache::add($key . ':mfa-timer', $value, $expires);
    }

    /**
     * Get Mfa attempts
     *
     * @param string $key
     *
     * @return array|int|mixed
     */
    private function attempts($key)
    {
        if (Cache::has($key . ':mfa')) {
            return Cache::get($key . ':mfa');
        }

        return 0;
    }

    /**
     * Get Mfa failed
     *
     * @param string $key
     *
     * @return array|int|mixed
     */
    private function failed($key)
    {
        if (Cache::has($key . ':mfa-failed')) {
            return Cache::get($key . ':mfa-failed');
        }

        return 0;
    }

    /**
     * Get Mfa timer
     *
     * @param string $key
     *
     * @return array|int|mixed
     */
    private function timer($key)
    {
        if (Cache::has($key . ':mfa-timer')) {
            return Cache::get($key . ':mfa-timer');
        }

        return 0;
    }

    /**
     * Get the number of seconds until the "key" is accessible again.
     *
     * @param  string  $key
     *
     * @return int
     */
    private function availableIn($key)
    {
        return $this->timer($key) - $this->currentTime();
    }

    /**
     * Get the number of minutes to throttle for.
     *
     * @return int
     */
    private function decayMinutes()
    {
        return $this->decayMinutes;
    }

    /**
     * Get the maximum number of attempts to allow.
     *
     * @return int
     */
    private function maxAttempts()
    {
        return $this->maxAttempts;
    }
}
