import axios from "axios";

const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || "http://localhost:8000/api",
  withCredentials: true,
  headers: {
    "Content-Type": "application/json",
    Accept: "application/json",
  },
});

// Intercepteur pour ajouter le token d'authentification
api.interceptors.request.use(
  (config) => {
    const token = localStorage.getItem("token");
    if (token) {
      config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
  },
  (error) => {
    return Promise.reject(error);
  }
);

// Intercepteur pour gérer les erreurs d'authentification
api.interceptors.response.use(
  (response) => response,
  (error) => {
    const requestUrl = error.config?.url || "";
    const isAuthAttempt =
      requestUrl.includes("/login") ||
      requestUrl.includes("/verify-otp") ||
      requestUrl.includes("/resend-otp") ||
      requestUrl.includes("/register");

    if (error.response?.status === 401 && !isAuthAttempt) {
      localStorage.removeItem("token");
      localStorage.removeItem("user");
      if (window.location.pathname !== "/login") {
        window.location.href = "/login";
      }
    }
    return Promise.reject(error);
  }
);

export default api;

// Services API
export const authService = {
  login: (credentials: { matricule: string; password: string }) =>
    api.post("/login", credentials),
  verifyOtp: (data: { challenge_token: string; otp: string }) =>
    api.post("/verify-otp", data),
  resendOtp: (data: { challenge_token: string }) =>
    api.post("/resend-otp", data),
  register: (data: {
    matricule: string;
    email: string;
    password: string;
    password_confirmation: string;
    name?: string;
    service?: string;
  }) => api.post("/register", data),
  logout: () => api.post("/logout"),
  me: () => api.get("/me"),
};

export const incidentService = {
  // Liste des incidents
  getAll: (params?: {
    page?: number;
    per_page?: number;
    statut?: string;
    type?: string;
    priorite?: string;
    date_debut?: string;
    date_fin?: string;
  }) => api.get("/incidents", { params }),

  // Mes incidents (pour l'utilisateur connecté)
  getMine: (params?: { page?: number; statut?: string }) =>
    api.get("/incidents/mes-incidents", { params }),

  // Mes interventions (pour les maintenanciers)
  getMyInterventions: (params?: { statut?: string }) =>
    api.get("/incidents/mes-interventions", { params }),

  // Détail d'un incident
  getOne: (id: number) => api.get(`/incidents/${id}`),

  // Créer un incident
  create: (data: FormData) =>
    api.post("/incidents", data, {
      headers: { "Content-Type": "multipart/form-data" },
    }),

  // Mettre à jour un incident
  update: (id: number, data: object) => api.put(`/incidents/${id}`, data),

  // Supprimer un incident
  delete: (id: number) => api.delete(`/incidents/${id}`),

  // Affecter un incident à un maintenancier
  affecter: (
    id: number,
    data: { maintenancier_id: number; instructions?: string }
  ) => api.post(`/incidents/${id}/affecter`, data),

  // Prendre en charge un incident (maintenancier)
  prendreEnCharge: (id: number) =>
    api.post(`/incidents/${id}/prendre-en-charge`),

  // Résoudre un incident (maintenancier)
  resoudre: (id: number, data: { rapport_intervention: string }) =>
    api.post(`/incidents/${id}/resoudre`, data),

  // Valider/Clôturer un incident (auteur)
  valider: (
    id: number,
    data: { note: number; commentaire_validation?: string }
  ) => api.post(`/incidents/${id}/valider`, data),

  // Rejeter la résolution (auteur)
  rejeter: (id: number, data: { motif: string }) =>
    api.post(`/incidents/${id}/rejeter`, data),
};

export const userService = {
  // Liste des utilisateurs
  getAll: (params?: { role?: string; search?: string; page?: number }) =>
    api.get("/users", { params }),

  // Liste des maintenanciers (actifs uniquement)
  getMaintenanciers: () => api.get("/users/maintenanciers"),

  // Détail d'un utilisateur
  getOne: (id: number) => api.get(`/users/${id}`),

  // Créer un utilisateur (admin)
  create: (data: object) => api.post("/users", data),

  // Mettre à jour un utilisateur
  update: (id: number, data: object) => api.put(`/users/${id}`, data),

  // Réinitialiser le mot de passe (admin)
  resetPassword: (id: number, data: { password: string }) =>
    api.put(`/users/${id}/reset-password`, data),

  // Supprimer un utilisateur
  delete: (id: number) => api.delete(`/users/${id}`),
};

export const matriculeService = {
  getAll: (params?: {
    statut?: string;
    search?: string;
    page?: number;
    per_page?: number;
    available_only?: boolean;
    all?: boolean;
  }) => api.get("/matricules", { params }),

  getAvailable: () =>
    api.get("/matricules", {
      params: { available_only: true, statut: "ACTIF", all: true },
    }),

  getOne: (id: number) => api.get(`/matricules/${id}`),

  create: (data: {
    matricule: string;
    nom_prenoms: string;
    telephone: string;
    service?: string;
    statut?: "ACTIF" | "INACTIF";
  }) => api.post("/matricules", data),

  update: (
    id: number,
    data: {
      matricule?: string;
      nom_prenoms?: string;
      telephone?: string;
      service?: string;
      statut?: "ACTIF" | "INACTIF";
    }
  ) => api.put(`/matricules/${id}`, data),

  toggleStatus: (id: number) => api.patch(`/matricules/${id}/toggle-status`),

  importCsv: (formData: FormData) =>
    api.post("/matricules/import", formData, {
      headers: { "Content-Type": "multipart/form-data" },
    }),

  delete: (id: number) => api.delete(`/matricules/${id}`),
};

export const reportService = {
  // Fiche d'intervention PDF
  getFicheIntervention: (incidentId: number) =>
    api.get(`/reports/fiche-intervention/${incidentId}`, {
      responseType: "blob",
    }),

  // Statistiques / Restitutions
  getStatistiques: (params: { date_debut: string; date_fin: string }) =>
    api.get("/reports/statistiques", { params }),

  // Export des incidents
  exportIncidents: (params: {
    date_debut: string;
    date_fin: string;
    format: "pdf" | "excel";
  }) => api.get("/reports/export", { params, responseType: "blob" }),
};
