import { describe, it, expect, beforeEach, vi } from "vitest";
import { setActivePinia, createPinia } from "pinia";
import { useAuthStore } from "@/stores/auth";
import { authService } from "@/services/api";

// Mock du service API
vi.mock("@/services/api", () => ({
  authService: {
    login: vi.fn(),
    verifyOtp: vi.fn(),
    resendOtp: vi.fn(),
    register: vi.fn(),
    logout: vi.fn(),
    me: vi.fn(),
  },
}));

describe("Auth Store (Matricule + OTP)", () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();

    const storageMap = new Map<string, string>();
    vi.mocked(localStorage.getItem).mockImplementation((k: string) => storageMap.get(k) ?? null);
    vi.mocked(localStorage.setItem).mockImplementation((k: string, v: string) => {
      storageMap.set(k, v);
    });
    vi.mocked(localStorage.removeItem).mockImplementation((k: string) => {
      storageMap.delete(k);
    });
    vi.mocked(localStorage.clear).mockImplementation(() => {
      storageMap.clear();
    });

    sessionStorage.clear();
  });

  describe("État initial", () => {
    it("doit avoir un utilisateur null par défaut", () => {
      const store = useAuthStore();
      expect(store.user).toBeNull();
      expect(store.otpChallenge).toBeNull();
      expect(store.hasPendingOtp).toBe(false);
    });

    it("doit avoir isAuthenticated à false sans token", () => {
      const store = useAuthStore();
      expect(store.isAuthenticated).toBe(false);
    });

    it("doit avoir loading à false par défaut", () => {
      const store = useAuthStore();
      expect(store.loading).toBe(false);
    });
  });

  describe("login + verifyOtp + resendOtp", () => {
    it("doit initier le challenge OTP sans authentifier avant validation OTP", async () => {
      vi.mocked(authService.login).mockResolvedValue({
        data: {
          requires_otp: true,
          challenge_token: "challenge-123",
          masked_telephone: "+225 •••• 0101",
          expires_in: 300,
          resend_cooldown: 60,
        },
      } as any);

      const store = useAuthStore();
      const result = await store.login("usr001", "password");

      expect(result).toBe(true);
      expect(authService.login).toHaveBeenCalledWith({
        matricule: "USR001",
        password: "password",
      });
      expect(store.hasPendingOtp).toBe(true);
      expect(store.otpChallenge?.challenge_token).toBe("challenge-123");
      expect(store.isAuthenticated).toBe(false);
      expect(store.token).toBeNull();
    });

    it("doit authentifier l'utilisateur après validation OTP réussie", async () => {
      const mockUser = {
        id: 1,
        name: "Jean Dupont",
        email: "jean.dupont@dgtcp.ci",
        matricule: "USR001",
        role: "UTILISATEUR" as const,
        is_active: true,
      };

      vi.mocked(authService.login).mockResolvedValue({
        data: {
          requires_otp: true,
          challenge_token: "challenge-123",
          masked_telephone: "+225 •••• 0101",
          expires_in: 300,
          resend_cooldown: 60,
        },
      } as any);

      vi.mocked(authService.verifyOtp).mockResolvedValue({
        data: {
          token: "sanctum-token-abc",
          user: mockUser,
          redirect_to: "/",
        },
      } as any);

      const store = useAuthStore();
      await store.login("USR001", "password");
      const verified = await store.verifyOtp("123456");

      expect(verified).toBe(true);
      expect(authService.verifyOtp).toHaveBeenCalledWith({
        challenge_token: "challenge-123",
        otp: "123456",
      });
      expect(store.user).toEqual(mockUser);
      expect(store.token).toBe("sanctum-token-abc");
      expect(store.isAuthenticated).toBe(true);
      expect(store.hasPendingOtp).toBe(false);
      expect(localStorage.setItem).toHaveBeenCalledWith("token", "sanctum-token-abc");
    });

    it("doit gérer les erreurs de connexion et de vérification OTP", async () => {
      vi.mocked(authService.login).mockRejectedValue({
        response: { data: { message: "Matricule ou mot de passe incorrect" } },
      });

      const store = useAuthStore();
      const loginOk = await store.login("BAD001", "wrong");

      expect(loginOk).toBe(false);
      expect(store.error).toBe("Matricule ou mot de passe incorrect");
      expect(store.isAuthenticated).toBe(false);

      vi.mocked(authService.verifyOtp).mockRejectedValue({
        response: { data: { message: "Code OTP incorrect" } },
      });
      store.otpChallenge = {
        challenge_token: "challenge-xyz",
        masked_telephone: "+225 •••• 0101",
        expires_in: 300,
        resend_cooldown: 60,
        matricule: "USR001",
        expires_at: Date.now() + 300000,
      };

      const verifyOk = await store.verifyOtp("000000");
      expect(verifyOk).toBe(false);
      expect(store.error).toBe("Code OTP incorrect");
      expect(store.isAuthenticated).toBe(false);
    });

    it("doit permettre le renvoi de l'OTP", async () => {
      vi.mocked(authService.resendOtp).mockResolvedValue({
        data: {
          masked_telephone: "+225 •••• 0101",
          expires_in: 300,
          resend_cooldown: 60,
        },
      } as any);

      const store = useAuthStore();
      store.otpChallenge = {
        challenge_token: "challenge-xyz",
        masked_telephone: "+225 •••• 0101",
        expires_in: 120,
        resend_cooldown: 60,
        matricule: "USR001",
        expires_at: Date.now() + 120000,
      };

      const resent = await store.resendOtp();
      expect(resent).toBe(true);
      expect(authService.resendOtp).toHaveBeenCalledWith({
        challenge_token: "challenge-xyz",
      });
    });
  });

  describe("register", () => {
    it("doit inscrire un utilisateur avec matricule sans connecter avant OTP", async () => {
      vi.mocked(authService.register).mockResolvedValue({
        data: {
          requires_otp_login: true,
          user: { id: 2, matricule: "USR004", role: "UTILISATEUR" },
        },
      } as any);

      const store = useAuthStore();
      const result = await store.register({
        matricule: "usr004",
        email: "awa@dgtcp.ci",
        password: "Password123!",
        password_confirmation: "Password123!",
      });

      expect(result).toBe(true);
      expect(authService.register).toHaveBeenCalledWith({
        matricule: "USR004",
        email: "awa@dgtcp.ci",
        password: "Password123!",
        password_confirmation: "Password123!",
      });
      expect(store.isAuthenticated).toBe(false);
      expect(store.token).toBeNull();
    });

    it("doit gérer les erreurs d'inscription", async () => {
      vi.mocked(authService.register).mockRejectedValue({
        response: {
          data: {
            message: "Ce matricule n'existe pas dans le référentiel DGTCP.",
          },
        },
      });

      const store = useAuthStore();
      const result = await store.register({
        matricule: "NOEXIST",
        email: "test@dgtcp.ci",
        password: "Password123!",
        password_confirmation: "Password123!",
      });

      expect(result).toBe(false);
      expect(store.error).toBe("Ce matricule n'existe pas dans le référentiel DGTCP.");
    });
  });

  describe("logout", () => {
    it("doit déconnecter l'utilisateur et réinitialiser les états", async () => {
      vi.mocked(authService.logout).mockResolvedValue({} as any);

      const store = useAuthStore();
      store.user = { id: 1, name: "Test", role: "UTILISATEUR" } as any;
      store.token = "test-token";

      await store.logout();

      expect(store.user).toBeNull();
      expect(store.token).toBeNull();
      expect(localStorage.removeItem).toHaveBeenCalledWith("token");
      expect(localStorage.removeItem).toHaveBeenCalledWith("user");
    });

    it("doit déconnecter même si l'API échoue", async () => {
      vi.mocked(authService.logout).mockRejectedValue(new Error("Network error"));

      const store = useAuthStore();
      store.user = { id: 1, name: "Test", role: "UTILISATEUR" } as any;
      store.token = "test-token";

      await store.logout();

      expect(store.user).toBeNull();
      expect(store.token).toBeNull();
    });
  });

  describe("Computed properties et rôles", () => {
    it("vérifie les 4 rôles correctement", () => {
      const store = useAuthStore();

      store.user = { id: 1, role: "ADMIN" } as any;
      expect(store.isAdmin).toBe(true);
      expect(store.isChefService).toBe(true);
      expect(store.hasRole("ADMIN")).toBe(true);

      store.user = { id: 2, role: "CHEF_SERVICE" } as any;
      expect(store.isChefService).toBe(true);
      expect(store.isAdmin).toBe(false);
      expect(store.hasRole(["ADMIN", "CHEF_SERVICE"])).toBe(true);

      store.user = { id: 3, role: "MAINTENANCIER" } as any;
      expect(store.isMaintenancier).toBe(true);

      store.user = { id: 4, role: "UTILISATEUR" } as any;
      expect(store.isUtilisateur).toBe(true);
    });
  });
});
