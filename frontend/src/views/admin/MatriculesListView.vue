<script setup lang="ts">
import { ref, onMounted, watch } from "vue";
import { matriculeService } from "@/services/api";
import type { Matricule, MatriculeStatut } from "@/types";
import {
  MagnifyingGlassIcon,
  PlusIcon,
  PencilSquareIcon,
  TrashIcon,
  CheckCircleIcon,
  XCircleIcon,
  FunnelIcon,
  ArrowUpTrayIcon,
  ArrowDownTrayIcon,
} from "@heroicons/vue/24/outline";

const matricules = ref<Matricule[]>([]);
const loading = ref(false);
const error = ref<string | null>(null);
const successMessage = ref<string | null>(null);
const searchQuery = ref("");
const selectedStatut = ref("");
const pagination = ref({
  currentPage: 1,
  lastPage: 1,
  total: 0,
});

// Modals
const showCreateModal = ref(false);
const showEditModal = ref(false);
const showDeleteModal = ref(false);
const showImportModal = ref(false);
const selectedMatricule = ref<Matricule | null>(null);
const actionLoading = ref(false);

const createForm = ref({
  matricule: "",
  nom_prenoms: "",
  telephone: "",
  service: "",
  statut: "ACTIF" as MatriculeStatut,
});

const editForm = ref({
  matricule: "",
  nom_prenoms: "",
  telephone: "",
  service: "",
  statut: "ACTIF" as MatriculeStatut,
});

const importFile = ref<File | null>(null);
const importSummary = ref<{
  created: number;
  updated: number;
  errors_count: number;
  errors: string[];
} | null>(null);

async function fetchMatricules(page = 1) {
  loading.value = true;
  error.value = null;

  try {
    const params: Record<string, string | number> = { page };
    if (selectedStatut.value) params.statut = selectedStatut.value;
    if (searchQuery.value) params.search = searchQuery.value;

    const response = await matriculeService.getAll(params);
    matricules.value = response.data.data;
    pagination.value = {
      currentPage: response.data.current_page,
      lastPage: response.data.last_page,
      total: response.data.total,
    };
  } catch (err: any) {
    error.value =
      err.response?.data?.message || "Erreur lors du chargement des matricules";
  } finally {
    loading.value = false;
  }
}

async function createMatricule() {
  actionLoading.value = true;
  error.value = null;
  try {
    await matriculeService.create({
      ...createForm.value,
      matricule: createForm.value.matricule.trim().toUpperCase(),
    });
    showCreateModal.value = false;
    createForm.value = {
      matricule: "",
      nom_prenoms: "",
      telephone: "",
      service: "",
      statut: "ACTIF",
    };
    successMessage.value = "Matricule ajouté au référentiel avec succès.";
    await fetchMatricules(1);
  } catch (err: any) {
    error.value =
      err.response?.data?.message || "Erreur lors de l'ajout du matricule";
  } finally {
    actionLoading.value = false;
  }
}

function openEditModal(item: Matricule) {
  selectedMatricule.value = item;
  editForm.value = {
    matricule: item.matricule,
    nom_prenoms: item.nom_prenoms,
    telephone: item.telephone,
    service: item.service || "",
    statut: item.statut,
  };
  showEditModal.value = true;
}

async function updateMatricule() {
  if (!selectedMatricule.value) return;
  actionLoading.value = true;
  error.value = null;
  try {
    await matriculeService.update(selectedMatricule.value.id, {
      ...editForm.value,
      matricule: editForm.value.matricule.trim().toUpperCase(),
    });
    showEditModal.value = false;
    successMessage.value = "Matricule mis à jour avec succès.";
    await fetchMatricules(pagination.value.currentPage);
  } catch (err: any) {
    error.value =
      err.response?.data?.message || "Erreur lors de la mise à jour";
  } finally {
    actionLoading.value = false;
  }
}

async function toggleStatus(item: Matricule) {
  error.value = null;
  try {
    await matriculeService.toggleStatus(item.id);
    await fetchMatricules(pagination.value.currentPage);
  } catch (err: any) {
    error.value =
      err.response?.data?.message || "Erreur lors du changement de statut";
  }
}

function openDeleteModal(item: Matricule) {
  selectedMatricule.value = item;
  showDeleteModal.value = true;
}

async function deleteMatricule() {
  if (!selectedMatricule.value) return;
  actionLoading.value = true;
  error.value = null;
  try {
    await matriculeService.delete(selectedMatricule.value.id);
    showDeleteModal.value = false;
    selectedMatricule.value = null;
    successMessage.value = "Matricule supprimé du référentiel.";
    await fetchMatricules(pagination.value.currentPage);
  } catch (err: any) {
    error.value =
      err.response?.data?.message || "Impossible de supprimer ce matricule";
  } finally {
    actionLoading.value = false;
  }
}

function handleFileChange(event: Event) {
  const input = event.target as HTMLInputElement;
  importFile.value = input.files?.[0] || null;
}

async function submitImport() {
  if (!importFile.value) return;
  actionLoading.value = true;
  error.value = null;
  importSummary.value = null;
  try {
    const formData = new FormData();
    formData.append("file", importFile.value);
    const response = await matriculeService.importCsv(formData);
    importSummary.value = response.data.summary;
    successMessage.value = response.data.message;
    await fetchMatricules(1);
  } catch (err: any) {
    error.value =
      err.response?.data?.message || "Erreur lors de l'importation CSV";
  } finally {
    actionLoading.value = false;
  }
}

function downloadTemplateCsv() {
  const csvContent =
    "matricule;nom_prenoms;telephone;service;statut\n" +
    "USR010;Koffi Yao;+2250700000010;Direction Comptabilité;ACTIF\n" +
    "USR011;Aminata Diallo;+2250700000011;Service Budget;ACTIF\n";
  const blob = new Blob([csvContent], { type: "text/csv;charset=utf-8;" });
  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");
  link.href = url;
  link.download = "modele_matricules_dgtcp.csv";
  link.click();
  URL.revokeObjectURL(url);
}

watch([searchQuery, selectedStatut], () => {
  fetchMatricules(1);
});

onMounted(() => {
  fetchMatricules();
});
</script>

<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div class="space-y-1">
        <h1 class="text-2xl font-bold text-slate-800 tracking-tight">
          Référentiel des matricules
        </h1>
        <p class="text-sm text-slate-500 font-medium">
          {{ pagination.total }} matricule(s) enregistré(s)
        </p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button
          @click="
            importSummary = null;
            importFile = null;
            showImportModal = true;
          "
          class="inline-flex items-center justify-center px-4 py-2.5 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 font-semibold rounded-xl text-sm transition-colors shadow-sm gap-2"
        >
          <ArrowUpTrayIcon class="h-4.5 w-4.5" />
          Importer CSV
        </button>
        <button
          @click="showCreateModal = true"
          class="inline-flex items-center justify-center px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-xl text-sm transition-colors shadow-sm shadow-indigo-600/10 gap-2"
        >
          <PlusIcon class="h-4.5 w-4.5" />
          Nouveau matricule
        </button>
      </div>
    </div>

    <!-- Filtres -->
    <div class="bg-white border border-slate-200/80 rounded-2xl p-4 shadow-sm">
      <div class="flex flex-col sm:flex-row gap-4">
        <div class="flex-1 relative">
          <MagnifyingGlassIcon
            class="absolute left-3.5 top-1/2 transform -translate-y-1/2 h-4.5 w-4.5 text-slate-400"
          />
          <input
            v-model="searchQuery"
            type="text"
            placeholder="Rechercher par matricule, nom, téléphone, service..."
            class="block w-full rounded-xl border border-slate-200 bg-slate-50/50 pl-10 pr-4 py-2.5 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 focus:bg-white transition-all"
          />
        </div>

        <div class="flex items-center gap-2">
          <FunnelIcon class="h-4.5 w-4.5 text-slate-400" />
          <select
            v-model="selectedStatut"
            class="block w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 focus:bg-white transition-all min-w-[160px]"
          >
            <option value="">Tous les statuts</option>
            <option value="ACTIF">Actif</option>
            <option value="INACTIF">Inactif</option>
          </select>
        </div>
      </div>
    </div>

    <!-- Messages -->
    <div
      v-if="successMessage"
      class="bg-emerald-50 border border-emerald-200 text-emerald-700 p-4 rounded-2xl text-sm font-semibold flex items-center justify-between"
    >
      <span>{{ successMessage }}</span>
      <button @click="successMessage = null" class="font-bold text-lg leading-none">&times;</button>
    </div>

    <div
      v-if="error"
      class="bg-red-50 border border-red-100 text-red-650 p-4 rounded-2xl text-sm font-semibold flex items-center justify-between"
    >
      <span>{{ error }}</span>
      <button @click="error = null" class="font-bold text-lg leading-none">&times;</button>
    </div>

    <!-- Table -->
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-sm overflow-hidden">
      <div v-if="loading" class="flex flex-col items-center justify-center py-16 gap-2">
        <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-indigo-600"></div>
        <p class="text-xs text-slate-450 font-semibold">Chargement...</p>
      </div>

      <template v-else>
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50/75">
              <tr>
                <th class="px-6 py-3.5 text-left text-xs font-bold text-slate-450 uppercase tracking-wider">Matricule</th>
                <th class="px-6 py-3.5 text-left text-xs font-bold text-slate-450 uppercase tracking-wider">Nom et prénoms</th>
                <th class="px-6 py-3.5 text-left text-xs font-bold text-slate-450 uppercase tracking-wider">Téléphone OTP</th>
                <th class="px-6 py-3.5 text-left text-xs font-bold text-slate-450 uppercase tracking-wider">Service</th>
                <th class="px-6 py-3.5 text-left text-xs font-bold text-slate-450 uppercase tracking-wider">Compte lié</th>
                <th class="px-6 py-3.5 text-left text-xs font-bold text-slate-450 uppercase tracking-wider">Statut</th>
                <th class="px-6 py-3.5 text-right text-xs font-bold text-slate-450 uppercase tracking-wider">Actions</th>
              </tr>
            </thead>
            <tbody class="bg-white divide-y divide-slate-100">
              <tr v-for="item in matricules" :key="item.id" class="hover:bg-slate-50/50 transition-colors">
                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-indigo-700">
                  {{ item.matricule }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-slate-800">
                  {{ item.nom_prenoms }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-600 font-mono">
                  {{ item.telephone }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-500">
                  {{ item.service || "-" }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-xs">
                  <div v-if="item.user" class="space-y-0.5">
                    <span class="inline-flex px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 font-bold">
                      {{ item.user.role }}
                    </span>
                    <div class="text-slate-500">{{ item.user.email }}</div>
                  </div>
                  <span v-else class="text-slate-400 italic">Disponible</span>
                </td>
                <td class="px-6 py-4 whitespace-nowrap">
                  <button
                    @click="toggleStatus(item)"
                    :class="
                      item.statut === 'ACTIF'
                        ? 'text-emerald-600 bg-emerald-50 border border-emerald-100 hover:bg-emerald-100/50'
                        : 'text-red-650 bg-red-50 border border-red-100 hover:bg-red-100/50'
                    "
                    class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-bold transition-colors"
                  >
                    <CheckCircleIcon v-if="item.statut === 'ACTIF'" class="h-4 w-4 mr-1" />
                    <XCircleIcon v-else class="h-4 w-4 mr-1" />
                    {{ item.statut === 'ACTIF' ? 'Actif' : 'Inactif' }}
                  </button>
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                  <div class="flex items-center justify-end gap-2">
                    <button
                      @click="openEditModal(item)"
                      class="inline-flex text-slate-400 hover:text-indigo-600 bg-slate-50 hover:bg-indigo-50 border border-slate-150 rounded-lg p-1.5 transition-colors"
                      title="Modifier"
                    >
                      <PencilSquareIcon class="h-4.5 w-4.5" />
                    </button>
                    <button
                      v-if="!item.user"
                      @click="openDeleteModal(item)"
                      class="inline-flex text-slate-400 hover:text-red-650 bg-slate-50 hover:bg-red-50 border border-slate-150 rounded-lg p-1.5 transition-colors"
                      title="Supprimer"
                    >
                      <TrashIcon class="h-4.5 w-4.5" />
                    </button>
                  </div>
                </td>
              </tr>
              <tr v-if="matricules.length === 0">
                <td colspan="7" class="px-6 py-8 text-center text-slate-500 font-medium">
                  Aucun matricule trouvé.
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div
          v-if="pagination.lastPage > 1"
          class="bg-white px-6 py-4 flex items-center justify-between border-t border-slate-100"
        >
          <p class="text-sm text-slate-500 font-medium">
            Page <span class="font-bold text-slate-800">{{ pagination.currentPage }}</span> sur
            <span class="font-bold text-slate-800">{{ pagination.lastPage }}</span>
          </p>
          <div class="flex gap-1.5">
            <button
              v-for="page in pagination.lastPage"
              :key="page"
              @click="fetchMatricules(page)"
              :class="
                page === pagination.currentPage
                  ? 'bg-indigo-600 text-white border-transparent'
                  : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
              "
              class="px-3 py-1.5 border text-sm font-semibold rounded-lg transition-colors"
            >
              {{ page }}
            </button>
          </div>
        </div>
      </template>
    </div>

    <!-- Modal Ajouter matricule -->
    <div v-if="showCreateModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-white border border-slate-100 rounded-3xl shadow-2xl max-w-md w-full p-6 space-y-5">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
          <h3 class="text-lg font-bold text-slate-800">Ajouter un matricule</h3>
          <button @click="showCreateModal = false" class="text-slate-400 hover:text-slate-600 text-xl font-bold">&times;</button>
        </div>

        <form @submit.prevent="createMatricule" class="space-y-4">
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Matricule *</label>
            <input v-model="createForm.matricule" type="text" required placeholder="Ex : USR010" class="block w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-sm uppercase" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Nom et prénoms *</label>
            <input v-model="createForm.nom_prenoms" type="text" required class="block w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-sm" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Téléphone (format international) *</label>
            <input v-model="createForm.telephone" type="tel" required placeholder="+2250700000010" class="block w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-sm" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Service d'affectation</label>
            <input v-model="createForm.service" type="text" class="block w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-sm" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Statut</label>
            <select v-model="createForm.statut" class="block w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-sm">
              <option value="ACTIF">Actif</option>
              <option value="INACTIF">Inactif</option>
            </select>
          </div>
          <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
            <button type="button" @click="showCreateModal = false" class="px-4 py-2 text-sm font-semibold text-slate-700 bg-slate-100 rounded-xl">Annuler</button>
            <button type="submit" :disabled="actionLoading" class="px-5 py-2 bg-indigo-600 text-white font-semibold rounded-xl text-sm disabled:opacity-50">
              {{ actionLoading ? "Enregistrement..." : "Ajouter" }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Modal Modifier matricule -->
    <div v-if="showEditModal && selectedMatricule" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-white border border-slate-100 rounded-3xl shadow-2xl max-w-md w-full p-6 space-y-5">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
          <h3 class="text-lg font-bold text-slate-800">Modifier {{ selectedMatricule.matricule }}</h3>
          <button @click="showEditModal = false" class="text-slate-400 hover:text-slate-600 text-xl font-bold">&times;</button>
        </div>

        <form @submit.prevent="updateMatricule" class="space-y-4">
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Matricule *</label>
            <input v-model="editForm.matricule" type="text" required class="block w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-sm uppercase" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Nom et prénoms *</label>
            <input v-model="editForm.nom_prenoms" type="text" required class="block w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-sm" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Téléphone *</label>
            <input v-model="editForm.telephone" type="tel" required class="block w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-sm" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Service</label>
            <input v-model="editForm.service" type="text" class="block w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-sm" />
          </div>
          <div>
            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Statut</label>
            <select v-model="editForm.statut" class="block w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-sm">
              <option value="ACTIF">Actif</option>
              <option value="INACTIF">Inactif</option>
            </select>
          </div>
          <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
            <button type="button" @click="showEditModal = false" class="px-4 py-2 text-sm font-semibold text-slate-700 bg-slate-100 rounded-xl">Annuler</button>
            <button type="submit" :disabled="actionLoading" class="px-5 py-2 bg-indigo-600 text-white font-semibold rounded-xl text-sm disabled:opacity-50">
              {{ actionLoading ? "Mise à jour..." : "Enregistrer" }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Modal Import CSV -->
    <div v-if="showImportModal" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-white border border-slate-100 rounded-3xl shadow-2xl max-w-lg w-full p-6 space-y-5">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
          <h3 class="text-lg font-bold text-slate-800">Importer des matricules (CSV)</h3>
          <button @click="showImportModal = false" class="text-slate-400 hover:text-slate-600 text-xl font-bold">&times;</button>
        </div>

        <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 text-xs text-slate-600 space-y-2">
          <p class="font-semibold text-slate-700">Colonnes attendues :</p>
          <p class="font-mono">matricule;nom_prenoms;telephone;service;statut</p>
          <button
            type="button"
            @click="downloadTemplateCsv"
            class="inline-flex items-center gap-1.5 text-indigo-600 hover:text-indigo-700 font-semibold"
          >
            <ArrowDownTrayIcon class="h-4 w-4" />
            Télécharger un modèle CSV
          </button>
        </div>

        <form @submit.prevent="submitImport" class="space-y-4">
          <input
            type="file"
            accept=".csv,.txt"
            required
            @change="handleFileChange"
            class="block w-full text-sm text-slate-600 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100"
          />

          <div v-if="importSummary" class="p-4 rounded-xl bg-slate-50 border border-slate-200 text-sm space-y-1">
            <p><strong>Ajoutés :</strong> {{ importSummary.created }}</p>
            <p><strong>Mis à jour :</strong> {{ importSummary.updated }}</p>
            <p><strong>Erreurs :</strong> {{ importSummary.errors_count }}</p>
            <ul v-if="importSummary.errors.length" class="text-xs text-red-600 list-disc pl-5 pt-1 max-h-32 overflow-y-auto">
              <li v-for="(err, idx) in importSummary.errors" :key="idx">{{ err }}</li>
            </ul>
          </div>

          <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
            <button type="button" @click="showImportModal = false" class="px-4 py-2 text-sm font-semibold text-slate-700 bg-slate-100 rounded-xl">Fermer</button>
            <button type="submit" :disabled="!importFile || actionLoading" class="px-5 py-2 bg-indigo-600 text-white font-semibold rounded-xl text-sm disabled:opacity-50">
              {{ actionLoading ? "Importation..." : "Importer" }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Modal Supprimer -->
    <div v-if="showDeleteModal && selectedMatricule" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
      <div class="bg-white border border-slate-100 rounded-3xl shadow-2xl max-w-sm w-full p-6 space-y-5 text-center">
        <h3 class="text-lg font-bold text-slate-800">Supprimer le matricule</h3>
        <p class="text-sm text-slate-500">
          Supprimer <strong>{{ selectedMatricule.matricule }}</strong> ({{ selectedMatricule.nom_prenoms }}) ?
        </p>
        <div class="flex justify-end gap-2">
          <button @click="showDeleteModal = false" class="px-4 py-2 text-sm font-semibold text-slate-700 bg-slate-100 rounded-xl">Annuler</button>
          <button @click="deleteMatricule" :disabled="actionLoading" class="px-5 py-2 bg-red-600 text-white font-semibold rounded-xl text-sm">
            Supprimer
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
