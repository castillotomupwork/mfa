import Vue from 'vue';

window.Vue = Vue;

window.axios = require('axios');

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

let token = document.head.querySelector('meta[name="csrf-token"]');

if (token) {
    window.axios.defaults.headers.common['X-CSRF-TOKEN'] = token.content;
} else {
    console.error('CSRF token not found');
}

Vue.component('mfa-main-component', require('../../components/mfa/MainComponent.vue').default);

const mfaMain = new Vue({
    el: '#mfaMain'
});
