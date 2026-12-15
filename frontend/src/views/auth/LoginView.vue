<script setup lang="ts">
import { ref, computed, onMounted } from "vue";
import { useRouter, useRoute } from "vue-router";
import { useAuthStore } from "@/stores/auth";

const authStore = useAuthStore();
const router = useRouter();
const route = useRoute();

const form = ref({
  matricule: "",
  password: "",
});
const loading = ref(false);
const errorMessage = ref("");

const registeredSuccess = computed(() => route.query.registered === "1");

async function handleSubmit() {
  loading.value = true;
  errorMessage.value = "";

  const success = await authStore.login(form.value.matricule, form.value.password);

  if (success) {
    router.push({
      name: "verify-otp",
      query: route.query.redirect ? { redirect: route.query.redirect } : undefined,
    });
  } else {
    errorMessage.value = authStore.error || "Erreur de connexion";
  }

  loading.value = false;
}

onMounted(() => {
  authStore.initAuth();
  if (authStore.isAuthenticated) {
    router.push("/");
  }
});
</script>

<template>
  <div class="min-h-screen w-full flex bg-slate-50 font-sans">
    <!-- Left Section: Abstract Gradient Background (Visible on lg screens) -->
    <div class="hidden lg:flex lg:w-1/2 relative overflow-hidden bg-gradient-to-br from-indigo-900 via-blue-900 to-indigo-800 flex-col justify-between p-12">
      <!-- Background Shapes -->
      <div class="absolute -top-24 -left-24 w-96 h-96 bg-white opacity-10 rounded-full blur-3xl"></div>
      <div class="absolute bottom-10 right-10 w-72 h-72 bg-blue-400 opacity-20 rounded-full blur-2xl"></div>
      
      <!-- Content -->
      <div class="relative z-10">
        <div class="flex items-center gap-3">
          <div class="h-10 w-10 bg-white/20 backdrop-blur-sm rounded-lg flex items-center justify-center border border-white/30">
            <svg class="h-6 w-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
            </svg>
          </div>
          <span class="text-white font-bold text-xl tracking-wide">IT Incident</span>
        </div>
      </div>
      
      <div class="relative z-10 mb-20">
        <h1 class="text-4xl md:text-5xl font-extrabold text-white leading-tight mb-6">
          Plateforme de Gestion <br/> des Incidents
        </h1>
        <p class="text-indigo-200 text-lg max-w-lg leading-relaxed">
          Direction Générale du Trésor et de la Comptabilité Publique. Authentification sécurisée par matricule professionnel et code OTP SMS.
        </p>
      </div>
      
      <div class="relative z-10 text-indigo-300 text-sm">
        &copy; {{ new Date().getFullYear() }} DGTCP. Tous droits réservés.
      </div>
    </div>

    <!-- Right Section: Login Form -->
    <div class="w-full lg:w-1/2 flex items-center justify-center p-6 sm:p-12 relative">
      <!-- Mobile Background Shapes -->
      <div class="absolute top-0 right-0 w-64 h-64 bg-indigo-100 rounded-full blur-3xl opacity-50 -z-10 lg:hidden"></div>
      <div class="absolute bottom-0 left-0 w-64 h-64 bg-blue-100 rounded-full blur-3xl opacity-50 -z-10 lg:hidden"></div>

      <div class="w-full max-w-md">
        <!-- Mobile Header (Hidden on lg screens) -->
        <div class="lg:hidden mb-10 text-center">
          <div class="mx-auto h-16 w-16 bg-gradient-to-br from-indigo-600 to-blue-600 rounded-2xl flex items-center justify-center shadow-lg shadow-indigo-200 mb-4">
            <svg class="h-8 w-8 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
            </svg>
          </div>
          <h2 class="text-3xl font-extrabold text-slate-900">Bienvenue</h2>
          <p class="mt-2 text-slate-500">Connectez-vous avec votre matricule</p>
        </div>

        <!-- Form Card -->
        <div class="bg-white/80 backdrop-blur-xl sm:bg-white shadow-2xl shadow-indigo-100/50 rounded-3xl p-8 border border-white/50 lg:border-none">
          <div class="hidden lg:block mb-8">
            <h2 class="text-3xl font-bold text-slate-900 mb-2">Connexion DGTCP</h2>
            <p class="text-slate-500">Entrez votre matricule professionnel et votre mot de passe.</p>
          </div>

          <form class="space-y-6" @submit.prevent="handleSubmit">
            <!-- Success Message after registration -->
            <div
              v-if="registeredSuccess"
              class="flex items-center gap-3 bg-emerald-50 text-emerald-700 p-4 rounded-xl text-sm border border-emerald-200 animate-fade-in"
            >
              <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
              </svg>
              <span>Compte créé avec succès. Connectez-vous pour recevoir votre code OTP par SMS.</span>
            </div>

            <!-- Error Message -->
            <div
              v-if="errorMessage"
              class="flex items-center gap-3 bg-red-50 text-red-600 p-4 rounded-xl text-sm border border-red-100 animate-fade-in"
            >
              <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
              <span>{{ errorMessage }}</span>
            </div>

            <div class="space-y-5">
              <!-- Matricule Input -->
              <div>
                <label for="matricule" class="block text-sm font-medium text-slate-700 mb-2">Matricule professionnel</label>
                <div class="relative">
                  <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                    <svg class="h-5 w-5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2" />
                    </svg>
                  </div>
                  <input
                    id="matricule"
                    v-model="form.matricule"
                    name="matricule"
                    type="text"
                    autocomplete="username"
                    required
                    class="block w-full pl-10 pr-3 py-3 border border-slate-200 rounded-xl text-slate-900 placeholder-slate-400 bg-slate-50 uppercase focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white transition-all duration-200 sm:text-sm"
                    placeholder="Ex : USR001"
                  />
                </div>
              </div>

              <!-- Password Input -->
              <div>
                <div class="flex items-center justify-between mb-2">
                  <label for="password" class="block text-sm font-medium text-slate-700">Mot de passe</label>
                </div>
                <div class="relative">
                  <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                    <svg class="h-5 w-5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                  </div>
                  <input
                    id="password"
                    v-model="form.password"
                    name="password"
                    type="password"
                    autocomplete="current-password"
                    required
                    class="block w-full pl-10 pr-3 py-3 border border-slate-200 rounded-xl text-slate-900 placeholder-slate-400 bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white transition-all duration-200 sm:text-sm"
                    placeholder="••••••••"
                  />
                </div>
              </div>
            </div>

            <!-- Submit Button -->
            <div>
              <button
                type="submit"
                :disabled="loading"
                class="w-full flex justify-center py-3 px-4 border border-transparent rounded-xl text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 disabled:opacity-70 disabled:cursor-not-allowed shadow-lg shadow-indigo-200 transition-all duration-200 hover:-translate-y-0.5 active:translate-y-0"
              >
                <div v-if="loading" class="flex items-center gap-2">
                  <svg class="animate-spin h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                  </svg>
                  <span>Vérification et envoi OTP...</span>
                </div>
                <span v-else>Recevoir le code OTP</span>
              </button>
            </div>
            
            <div class="relative flex items-center py-4">
              <div class="flex-grow border-t border-slate-200"></div>
              <span class="flex-shrink-0 px-4 text-slate-400 text-sm">Ou</span>
              <div class="flex-grow border-t border-slate-200"></div>
            </div>

            <!-- Register Link -->
            <div class="text-center">
              <p class="text-sm text-slate-600">
                Pas encore de compte ?
                <RouterLink
                  to="/register"
                  class="font-semibold text-indigo-600 hover:text-indigo-500 transition-colors"
                >
                  Créer un compte
                </RouterLink>
              </p>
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
