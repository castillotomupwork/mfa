<template>
    <div class="card-body">
        <h2>{{ trans_title }}</h2>
        <div v-if="success">
            <p class="text-muted">
                {{ trans_redirect }}
            </p>
        </div>
        <div v-else-if="isLogout">
            <small v-if="errorMsg != ''" class="error mt-2">
                {{ errorMsg }}
            </small>
            <small v-else class="error mt-2">
                {{ trans_unauthorized }}
            </small>
        </div>
        <div v-else>
            <p v-if="hasConfig" class="text-muted m-0">
                {{ trans_desc_1 }}
            </p>

            <div v-if="mfaLock">
                <p class="text-danger m-0 mt-4">{{ errorMsg }} {{ lockDownMessage }}</p>
            </div>
            <div v-else>
                <p v-if="channel == 'sms' && send_to != ''" class="text-muted m-0">
                    {{ trans_desc_2_sms }} ({{ send_to }}).
                    <br />
                    {{ trans_desc_3 }}
                </p>
                <p v-else-if="channel == 'email' && send_to != ''" class="text-muted m-0">
                    {{ trans_desc_2_email }} ({{ send_to }}).
                    <br />
                    {{ trans_desc_3 }}
                </p>

                <div class="my-4">
                    <input class="form-control"
                           type="text"
                           v-model="code"
                           v-on:keyup.enter="verify"
                           v-on:mousedown="code = ''"
                           ref="codeRef"
                           name="code"
                           value=""
                           required
                           autofocus
                    />

                    <small v-if="errorMsg != ''" class="error mt-2">
                        {{ errorMsg }}
                    </small>
                </div>

                <div v-if="resendCount >= resendLimit" class="row">
                    <div class="col">
                        <p class="text-muted">{{ trans_resend_limit }}</p>
                    </div>
                </div>
                <div v-else class="row">
                    <div class="col-6">
                        <button v-on:click="verify" class="btn btn-primary px-4" type="button">{{ trans_verify }}</button>
                    </div>

                    <div class="col-6 text-right">
                        <button v-if="isResend == true" v-on:click="resendCode" class="btn btn-link px-0" type="button">{{ trans_resend }}</button>
                        <p v-else class="text-muted my-2">{{ trans_resend_count | replace(':seconds', countDown) | pluralize(countDown, 'second', 'seconds') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
export default {
    name: 'MainComponent',

    props: {
        trans_title: String,
        trans_desc_1: String,
        trans_desc_2_sms: String,
        trans_desc_2_email: String,
        trans_desc_3: String,
        trans_verify: String,
        trans_resend: String,
        trans_resend_limit: String,
        trans_resend_count: String,
        trans_loading: String,
        trans_verifying: String,
        trans_redirecting: String,
        trans_redirect: String,
        trans_system_error: String,
        trans_try_again: String,
        trans_hour: String,
        trans_hours: String,
        trans_minute: String,
        trans_minutes: String,
        trans_second: String,
        trans_seconds: String,
        trans_unauthorized: String,
    },

    data() {
        return {
            send_to: '',
            channel: 'sms',
            code: '',
            errorMsg: '',
            loading: null,
            loadCount: 0,
            success: false,
            isResend: true,
            resendLimit: 3,
            resendCount: 0,
            countDown: 60,
            mfaLock: false,
            lockDownMessage: '',
            hasConfig: true,
            isLogout: false,
        };
    },

    methods: {
        auth() {
            this.createLoading(this.trans_loading);

            axios
                .get('/mfa/auth')
                .then((res) => {
                    if (res.data.error) {
                        this.errorMsg = res.data.error;

                        if (res.data.hasOwnProperty('no_config')) {
                            this.hasConfig = false;
                        }

                        if (res.data.hasOwnProperty('logout')) {
                            this.isLogout = true;
                        }

                        if (res.data.time) {
                            this.lockCountDown(res.data.time.h, res.data.time.i, res.data.time.s)
                        }

                        if (res.data.hasOwnProperty('lock')) {
                            this.resendCount = this.resendLimit;

                            this.mfaLock = true;
                        }
                    } else {
                        this.channel = res.data.channel;

                        this.send_to = res.data.send_to;
                    }

                    this.removeLoading();
                })
                .catch((error) => {
                    this.errorMsg = this.trans_system_error;

                    this.removeLoading();
                });
        },

        verify() {
            this.$refs.codeRef.blur();

            this.errorMsg = '';

            this.resetCountDown();

            this.createLoading(this.trans_verifying);

            axios
                .post('/mfa/verify', {'code': this.code})
                .then((res) => {
                    if (res.data.error) {
                        this.errorMsg = res.data.error;

                        if (res.data.hasOwnProperty('no_config')) {
                            this.hasConfig = false;
                        }

                        if (res.data.hasOwnProperty('logout')) {
                            this.isLogout = true;
                        }

                        if (res.data.time) {
                            this.lockCountDown(res.data.time.h, res.data.time.i, res.data.time.s)
                        }

                        if (res.data.hasOwnProperty('lock')) {
                            this.resendCount = this.resendLimit;

                            this.mfaLock = true;
                        }

                        this.removeLoading();
                    } else {
                        this.success = true;

                        this.removeLoading();

                        this.createLoading(this.trans_redirecting);

                        location.href = '/';
                    }
                })
                .catch((error) => {
                    this.errorMsg = this.trans_system_error;

                    if (error.response.status == 422) {
                        if (error.response.data.errors !== undefined) {
                            Object.entries(error.response.data.errors).forEach((error) => {
                                if (error[0] == 'code') {
                                    this.errorMsg = error[1][0];
                                }
                            });
                        }
                    }

                    this.removeLoading();
                });
        },

        resendCode() {
            this.resendCount++;

            if (this.resendCount < this.resendLimit) {
                this.errorMsg = '';

                this.code = '';

                this.isResend = false;

                this.countDownTimer();

                this.auth();
            }
        },

        countDownTimer() {
            if (this.countDown > 0) {
                setTimeout(() => {
                    this.countDown--;
                    this.countDownTimer();
                }, 1000);
            } else {
                this.resetCountDown();
            }
        },

        resetCountDown() {
            this.isResend = true;

            this.countDown = 60;
        },

        lockCountDown(h = 0, i = 0, s = 0) {
            if (h > 0 || i > 0 || s >= 0) {
                setTimeout(() => {
                    let msg = '';
                    let tmpMsg = '';

                    if (h > 0) {
                        if (h == 1) {
                            msg = '1 ' + this.trans_hour;
                        } else {
                            msg = h + ' ' + this.trans_hours;
                        }
                    }

                    if (i > 0 && i < 60) {
                        if (i == 1) {
                            tmpMsg = '1 ' + this.trans_minute;
                        } else {
                            tmpMsg = i + ' ' + this.trans_minutes;
                        }

                        if (msg == '') {
                            msg = tmpMsg;
                        } else {
                            msg = msg + ' ' + tmpMsg;
                        }
                    }

                    if (s > 0 && s < 60) {
                        if (s == 1) {
                            tmpMsg = '1 ' + this.trans_second;
                        } else {
                            tmpMsg = s + ' ' + this.trans_seconds;
                        }

                        if (msg == '') {
                            msg = tmpMsg;
                        } else {
                            msg = msg + ' ' + tmpMsg;
                        }
                    }

                    if (h > 0) {
                        if (i == 0 && s == 0) {
                            h--;
                            i = 60;
                            s = 60;
                        }
                    }

                    if (i > 0) {
                        if (s == 0) {
                            i--;
                            s = 60;
                        }
                    }

                    if (s > 0) {
                        s--;
                    }

                    if (msg == '') {
                        this.lockDownMessage = '';

                        this.lockDownMessage = '';

                        this.createLoading(this.trans_loading);

                        location.href = '/';
                    } else {
                        this.lockDownMessage = this.trans_try_again + ' ' + msg + '.';

                        this.lockCountDown(h, i, s);
                    }
                }, 1000);
            }
        },

        createLoading(message) {
            if (this.loadCount > 0) {
                this.loadCount++;
            } else {
                let box = $('<span>').html(message + '...');
                let innerBox = $('<div>', {
                    class: 'progress-bar progress-bar-striped progress-bar-animated',
                    role: 'progressbar',
                    'aria-valuenow': 100,
                    'aria-valuemin': 0,
                    'aria-valuemax': 100,
                }).append(box);
                let outerBox = $('<div>', {class: 'progress'}).append(innerBox);
                let loadingOverlay = $('<div>', {class: 'page-overlay'}).append(outerBox);

                this.loading = loadingOverlay;
                this.loadCount = 1;

                $('body').append(this.loading);
            }
        },

        removeLoading() {
            if (this.loading != null) {
                if (this.loadCount > 1) {
                    this.loadCount--;
                } else {
                    this.loading.remove();
                    this.loadCount = 0;
                    this.loading = null;
                }
            }
        },
    },

    filters: {
        replace(value, strFrom, strTo) {
            return value.replace(strFrom, strTo);
        },

        pluralize(value, count, single, plural) {
            if (count == 1) {
                return value;
            }

            return value.replace(single, plural);
        },
    },

    mounted() {
        this.auth();
    },
}
</script>