import { defineStore } from "pinia";
import { ref, computed } from "vue";
import { authService } from "@/services/api";
import type { OtpChallenge, RegisterFormData, User } from "@/types";

const OTP_CHALLENGE_KEY = "otp_challenge";

function loadStoredChallenge(): OtpChallenge | null {
  try {
    const raw = sessionStorage.getItem(OTP_CHALLENGE_KEY);
    if (!raw) return null;
    const parsed = JSON.parse(raw) as OtpChallenge;
    if (!parsed?.challenge_token) return null;
    return parsed;
  } catch {
    return null;
  }
}

export const useAuthStore = defineStore("auth", () => {
  const user = ref<User | null>(null);
  const token = ref<string | null>(localStorage.getItem("token"));
  const otpChallenge = ref<OtpChallenge | null>(loadStoredChallenge());
  const loading = ref(false);
  const error = ref<string | null>(null);

  // Computed
  const isAuthenticated = computed(() => !!token.value && !!user.value);
  const hasPendingOtp = computed(() => !!otpChallenge.value?.challenge_token);
  const isAdmin = computed(() => user.value?.role === "ADMIN");
  const isChefService = computed(
    () => user.value?.role === "CHEF_SERVICE" || user.value?.role === "ADMIN"
  );
  const isMaintenancier = computed(() => user.value?.role === "MAINTENANCIER");
  const isUtilisateur = computed(() => user.value?.role === "UTILISATEUR");

  function setOtpChallenge(challenge: OtpChallenge | null) {
    otpChallenge.value = challenge;
    if (challenge) {
      sessionStorage.setItem(OTP_CHALLENGE_KEY, JSON.stringify(challenge));
    } else {
      sessionStorage.removeItem(OTP_CHALLENGE_KEY);
    }
  }

  function clearOtpChallenge() {
    setOtpChallenge(null);
  }

  function getDefaultDashboardPath(): string {
    switch (user.value?.role) {
      case "ADMIN":
      case "CHEF_SERVICE":
      case "MAINTENANCIER":
      case "UTILISATEUR":
      default:
        return "/";
    }
  }

  // Actions
  async function login(matricule: string, password: string): Promise<boolean> {
    loading.value = true;
    error.value = null;

    try {
      const normalizedMatricule = matricule.trim().toUpperCase();
      const response = await authService.login({
        matricule: normalizedMatricule,
        password,
      });

      if (response.data.requires_otp && response.data.challenge_token) {
        const expiresIn = Number(response.data.expires_in ?? 300);
        setOtpChallenge({
          challenge_token: response.data.challenge_token,
          masked_telephone: response.data.masked_telephone || "",
          expires_in: expiresIn,
          resend_cooldown: Number(response.data.resend_cooldown ?? 60),
          matricule: normalizedMatricule,
          expires_at: Date.now() + expiresIn * 1000,
        });
        return true;
      }

      error.value = "Réponse d'authentification inattendue";
      return false;
    } catch (err: any) {
      clearOtpChallenge();
      error.value = err.response?.data?.message || "Erreur de connexion";
      return false;
    } finally {
      loading.value = false;
    }
  }

  async function verifyOtp(otp: string): Promise<boolean> {
    if (!otpChallenge.value?.challenge_token) {
      error.value = "Aucune session de vérification OTP active.";
      return false;
    }

    loading.value = true;
    error.value = null;

    try {
      const response = await authService.verifyOtp({
        challenge_token: otpChallenge.value.challenge_token,
        otp: otp.trim(),
      });

      token.value = response.data.token;
      user.value = response.data.user;
      localStorage.setItem("token", response.data.token);
      localStorage.setItem("user", JSON.stringify(response.data.user));
      clearOtpChallenge();
      return true;
    } catch (err: any) {
      error.value = err.response?.data?.message || "Code OTP invalide ou expiré";
      return false;
    } finally {
      loading.value = false;
    }
  }

  async function resendOtp(): Promise<boolean> {
    if (!otpChallenge.value?.challenge_token) {
      error.value = "Aucune session de vérification OTP active.";
      return false;
    }

    loading.value = true;
    error.value = null;

    try {
      const response = await authService.resendOtp({
        challenge_token: otpChallenge.value.challenge_token,
      });

      const expiresIn = Number(response.data.expires_in ?? 300);
      setOtpChallenge({
        ...otpChallenge.value,
        masked_telephone:
          response.data.masked_telephone || otpChallenge.value.masked_telephone,
        expires_in: expiresIn,
        resend_cooldown: Number(response.data.resend_cooldown ?? 60),
        expires_at: Date.now() + expiresIn * 1000,
      });

      return true;
    } catch (err: any) {
      error.value =
        err.response?.data?.message || "Impossible de renvoyer le code OTP";
      return false;
    } finally {
      loading.value = false;
    }
  }

  async function register(data: RegisterFormData): Promise<boolean> {
    loading.value = true;
    error.value = null;

    try {
      await authService.register({
        ...data,
        matricule: data.matricule.trim().toUpperCase(),
      });
      return true;
    } catch (err: any) {
      const validationErrors = err.response?.data?.errors;
      if (validationErrors) {
        const firstField = Object.keys(validationErrors)[0];
        if (firstField && validationErrors[firstField]?.[0]) {
          error.value = validationErrors[firstField][0];
          return false;
        }
      }
      error.value =
        err.response?.data?.message || "Erreur lors de l'inscription";
      return false;
    } finally {
      loading.value = false;
    }
  }

  async function logout() {
    try {
      if (token.value) {
        await authService.logout();
      }
    } catch {
      // Ignorer les erreurs réseau lors de la déconnexion
    } finally {
      token.value = null;
      user.value = null;
      clearOtpChallenge();
      localStorage.removeItem("token");
      localStorage.removeItem("user");
    }
  }

  async function fetchUser() {
    if (!token.value) return;

    loading.value = true;
    try {
      const response = await authService.me();
      user.value = response.data;
      localStorage.setItem("user", JSON.stringify(response.data));
    } catch {
      await logout();
    } finally {
      loading.value = false;
    }
  }

  function initAuth() {
    const storedUser = localStorage.getItem("user");
    if (storedUser && token.value) {
      try {
        user.value = JSON.parse(storedUser);
        fetchUser();
      } catch {
        logout();
      }
    }
  }

  function hasRole(role: string | string[]): boolean {
    if (!user.value) return false;
    if (Array.isArray(role)) {
      return role.includes(user.value.role);
    }
    return user.value.role === role;
  }

  return {
    // State
    user,
    token,
    otpChallenge,
    loading,
    error,
    // Computed
    isAuthenticated,
    hasPendingOtp,
    isAdmin,
    isChefService,
    isMaintenancier,
    isUtilisateur,
    // Actions
    login,
    verifyOtp,
    resendOtp,
    clearOtpChallenge,
    getDefaultDashboardPath,
    register,
    logout,
    fetchUser,
    initAuth,
    hasRole,
  };
});
