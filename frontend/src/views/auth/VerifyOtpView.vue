<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from "vue";
import { useRouter, useRoute } from "vue-router";
import { useAuthStore } from "@/stores/auth";

const authStore = useAuthStore();
const router = useRouter();
const route = useRoute();

const otpCode = ref("");
const errorMessage = ref("");
const infoMessage = ref("");
const loading = ref(false);
const resending = ref(false);
const expirySecondsLeft = ref(0);
const resendCooldownLeft = ref(0);
let timerInterval: ReturnType<typeof setInterval> | null = null;

const challenge = computed(() => authStore.otpChallenge);

const formattedExpiry = computed(() => {
  const mins = Math.floor(expirySecondsLeft.value / 60);
  const secs = expirySecondsLeft.value % 60;
  return `${String(mins).padStart(2, "0")}:${String(secs).padStart(2, "0")}`;
});

function syncTimers() {
  if (!challenge.value) {
    expirySecondsLeft.value = 0;
    return;
  }
  const diff = Math.max(0, Math.floor((challenge.value.expires_at - Date.now()) / 1000));
  expirySecondsLeft.value = diff;
}

function startTimers(initialCooldown = 60) {
  syncTimers();
  resendCooldownLeft.value = initialCooldown;
  if (timerInterval) clearInterval(timerInterval);
  timerInterval = setInterval(() => {
    syncTimers();
    if (resendCooldownLeft.value > 0) {
      resendCooldownLeft.value -= 1;
    }
  }, 1000);
}

function onOtpInput(event: Event) {
  const target = event.target as HTMLInputElement;
  otpCode.value = target.value.replace(/\D/g, "").slice(0, 6);
}

async function handleVerify() {
  if (otpCode.value.length !== 6) {
    errorMessage.value = "Veuillez saisir un code OTP à 6 chiffres.";
    return;
  }

  loading.value = true;
  errorMessage.value = "";
  infoMessage.value = "";

  const success = await authStore.verifyOtp(otpCode.value);

  if (success) {
    const redirect = (route.query.redirect as string) || authStore.getDefaultDashboardPath();
    router.push(redirect);
  } else {
    errorMessage.value = authStore.error || "Code OTP invalide ou expiré.";
  }

  loading.value = false;
}

async function handleResend() {
  if (resendCooldownLeft.value > 0 || resending.value) return;

  resending.value = true;
  errorMessage.value = "";
  infoMessage.value = "";

  const success = await authStore.resendOtp();

  if (success) {
    otpCode.value = "";
    infoMessage.value = "Un nouveau code OTP a été envoyé par SMS.";
    startTimers(challenge.value?.resend_cooldown ?? 60);
  } else {
    errorMessage.value = authStore.error || "Impossible de renvoyer le code OTP.";
  }

  resending.value = false;
}

function handleBackToLogin() {
  authStore.clearOtpChallenge();
  router.push({ name: "login" });
}

onMounted(() => {
  if (!authStore.hasPendingOtp) {
    router.replace({ name: "login" });
    return;
  }
  startTimers(challenge.value?.resend_cooldown ?? 60);
});

onUnmounted(() => {
  if (timerInterval) clearInterval(timerInterval);
});
</script>

<template>
  <div class="min-h-screen w-full flex bg-slate-50 font-sans">
    <!-- Left Section -->
    <div class="hidden lg:flex lg:w-1/2 relative overflow-hidden bg-gradient-to-br from-indigo-900 via-blue-900 to-indigo-800 flex-col justify-between p-12">
      <div class="absolute -top-24 -left-24 w-96 h-96 bg-white opacity-10 rounded-full blur-3xl"></div>
      <div class="absolute bottom-10 right-10 w-72 h-72 bg-blue-400 opacity-20 rounded-full blur-2xl"></div>

      <div class="relative z-10">
        <div class="flex items-center gap-3">
          <div class="h-10 w-10 bg-white/20 backdrop-blur-sm rounded-lg flex items-center justify-center border border-white/30">
            <svg class="h-6 w-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z" />
            </svg>
          </div>
          <span class="text-white font-bold text-xl tracking-wide">IT Incident</span>
        </div>
      </div>

      <div class="relative z-10 mb-20">
        <h1 class="text-4xl md:text-5xl font-extrabold text-white leading-tight mb-6">
          Vérification en <br /> Deux Étapes
        </h1>
        <p class="text-indigo-200 text-lg max-w-lg leading-relaxed">
          Direction Générale du Trésor et de la Comptabilité Publique. Saisissez le code à 6 chiffres envoyé par SMS pour accéder à votre espace.
        </p>
      </div>

      <div class="relative z-10 text-indigo-300 text-sm">
        &copy; {{ new Date().getFullYear() }} DGTCP. Tous droits réservés.
      </div>
    </div>

    <!-- Right Section -->
    <div class="w-full lg:w-1/2 flex items-center justify-center p-6 sm:p-12 relative">
      <div class="w-full max-w-md">
        <div class="bg-white/80 backdrop-blur-xl sm:bg-white shadow-2xl shadow-indigo-100/50 rounded-3xl p-8 border border-white/50 lg:border-none">
          <div class="mb-8">
            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 mb-3">
              Matricule : {{ challenge?.matricule }}
            </span>
            <h2 class="text-3xl font-bold text-slate-900 mb-2">Code de vérification</h2>
            <p class="text-slate-500 text-sm">
              Un code à 6 chiffres a été envoyé au numéro
              <strong class="text-slate-800">{{ challenge?.masked_telephone }}</strong>.
            </p>
          </div>

          <form class="space-y-6" @submit.prevent="handleVerify">
            <div
              v-if="infoMessage"
              class="flex items-center gap-3 bg-emerald-50 text-emerald-700 p-4 rounded-xl text-sm border border-emerald-200 animate-fade-in"
            >
              <span>{{ infoMessage }}</span>
            </div>

            <div
              v-if="errorMessage"
              class="flex items-center gap-3 bg-red-50 text-red-600 p-4 rounded-xl text-sm border border-red-100 animate-fade-in"
            >
              <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
              <span>{{ errorMessage }}</span>
            </div>

            <div>
              <div class="flex items-center justify-between mb-2">
                <label for="otp" class="block text-sm font-medium text-slate-700">Code OTP (6 chiffres)</label>
                <span
                  :class="[
                    'text-xs font-semibold',
                    expirySecondsLeft > 0 ? 'text-indigo-600' : 'text-red-600',
                  ]"
                >
                  {{ expirySecondsLeft > 0 ? `Expire dans ${formattedExpiry}` : 'Code expiré' }}
                </span>
              </div>
              <input
                id="otp"
                :value="otpCode"
                @input="onOtpInput"
                name="otp"
                type="text"
                inputmode="numeric"
                autocomplete="one-time-code"
                maxlength="6"
                required
                class="block w-full px-4 py-3.5 text-center text-2xl font-bold tracking-[0.5em] border border-slate-200 rounded-xl text-slate-900 placeholder-slate-300 bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white transition-all duration-200"
                placeholder="000000"
              />
            </div>

            <div>
              <button
                type="submit"
                :disabled="loading || otpCode.length !== 6"
                class="w-full flex justify-center py-3 px-4 border border-transparent rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 disabled:opacity-70 disabled:cursor-not-allowed shadow-lg shadow-indigo-200 transition-all duration-200"
              >
                <span v-if="loading">Vérification en cours...</span>
                <span v-else>Valider et accéder au tableau de bord</span>
              </button>
            </div>

            <div class="flex items-center justify-between pt-2 text-sm">
              <button
                type="button"
                @click="handleResend"
                :disabled="resendCooldownLeft > 0 || resending"
                class="font-semibold text-indigo-600 hover:text-indigo-500 disabled:text-slate-400 disabled:cursor-not-allowed transition-colors"
              >
                <span v-if="resending">Envoi en cours...</span>
                <span v-else-if="resendCooldownLeft > 0">
                  Renvoyer le code ({{ resendCooldownLeft }}s)
                </span>
                <span v-else>Renvoyer le code OTP</span>
              </button>

              <button
                type="button"
                @click="handleBackToLogin"
                class="font-medium text-slate-500 hover:text-slate-700 transition-colors"
              >
                Retour à la connexion
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
@keyframes fadeIn {
  from { opacity: 0; transform: translateY(-10px); }
  to { opacity: 1; transform: translateY(0); }
}
.animate-fade-in {
  animation: fadeIn 0.3s ease-out forwards;
}
</style>
