<x-layouts.guest>
    <x-errors class="mt-6" />
    <x-success class="mt-6" />

    <form class="mt-4 space-y-4" action="{{ route('loginPost') }}" method="POST">
        
        
        @csrf
        <div>
            <x-publicForm.text-input
                id="mobile"
                name="mobile_no"
                placeholder="Mobile Number"
                maxlength="12"
                autofocus autocomplete="off"
                :value="old('mobile_no')"
                class="w-full px-5 h-12 border border-gray-300 rounded-2xl focus:outline-none focus:ring-2 focus:ring-blue-500 text-lg"
                required />
        </div>
        <div>
            <x-publicForm.password-input
                id="password"
                name="password"
                placeholder="Password"
                autofocus autocomplete="off"
                class="w-full px-5 h-12 border border-gray-300 rounded-2xl focus:outline-none focus:ring-2 focus:ring-blue-500 text-lg" />
        </div>

        @if(config('auth.captcha_enabled'))
        <div class="flex flex-col sm:flex-row items-center gap-2">
            <x-publicForm.text-input
                id="captcha"
                name="captcha"
                placeholder="Captcha"
                :value="old('captcha')"
                class="w-full sm:w-[55%] h-12 px-5 text-lg border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500"
                required />
            <x-publicForm.captcha />
        </div>
        @endif
     
        @if(config('auth.otp_totp_enabled'))
            <div class="flex flex-col sm:flex-row items-center gap-2">
                <x-form.radio id="check_otp" name="otp_totp_type" label="OTP" value="12" />
                <x-form.radio id="check_totp" name="otp_totp_type" label="TOTP" value="13" />
            </div>
        @endif
        
        <x-publicForm.button id="submit_btn" type="submit" class="w-full h-12 bg-[#0e3e98f0] text-white text-lg font-semibold rounded-xl shadow-md hover:bg-[#0c3591] flex justify-center items-center gap-3">{{ config('auth.otp_totp_enabled') ? 'Send OTP' : 'Login' }}</x-publicForm.button>
    
    </form>
    
    @if(config('auth.otp_totp_enabled'))
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const radios = document.querySelectorAll('input[name="otp_totp_type"]');
            const submitBtn = document.getElementById('submit_btn');

            function updateButtonText() {
                const checkedRadio = document.querySelector('input[name="otp_totp_type"]:checked');
                if (checkedRadio && checkedRadio.value == '13') {
                    submitBtn.textContent = 'Send TOTP';
                } else {
                    submitBtn.textContent = 'Send OTP';
                }
            }

            radios.forEach(radio => {
                radio.addEventListener('change', updateButtonText);
            });

            updateButtonText();
        });
    </script>
    @endif
    <div class="text-right mt-2 text-blue-600 italic text-sm hover:underline cursor-pointer">
        <a href="{{ route('forget-password') }}">Forgot Password?</a>
    </div>
</x-layouts.guest>