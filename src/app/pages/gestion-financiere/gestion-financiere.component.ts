import { Component, OnInit, ChangeDetectorRef } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { HttpClient } from '@angular/common/http';
import { Router } from '@angular/router';
import { Cp2iApiService, AuthResponse } from '../../services/cp2i-api.service';

interface Entree {
  id?: number;
  edition_id: number;
  categorie: string;
  libelle: string;
  montant: number;
  statut: 'promesse' | 'encaisse' | 'annule';
  date_entree?: string;
  notes?: string;
}

interface Depense {
  id?: number;
  edition_id: number;
  categorie: string;
  libelle: string;
  montant_prevu: number;
  montant_reel?: number;
  statut: 'prevu' | 'paye' | 'annule';
  date_depense?: string;
  notes?: string;
}

@Component({
  selector: 'app-gestion-financiere',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './gestion-financiere.component.html',
  styleUrls: ['./gestion-financiere.component.css']
})
export class GestionFinanciereComponent implements OnInit {

  currentView: 'dashboard' | 'entrees' | 'depenses' = 'dashboard';
  editions: any[] = [];
  editionActive: any = null;

  kpis: any = {};
  entreesParCategorie: any[] = [];
  depensesParCategorie: any[] = [];

  entrees: Entree[] = [];
  depenses: Depense[] = [];

  // Filtres
  filtreStatutEntree = 'all';
  filtreCategorieEntree = 'all';
  filtreStatutDepense = 'all';
  filtreCategorieDepense = 'all';
  searchTerm = '';

  // Modals
  showEntreeModal = false;
  showDepenseModal = false;
  showDeleteModal = false;
  deleteTarget: { type: 'entree' | 'depense'; id: number } | null = null;

  entreeForm: Entree = { edition_id: 4, categorie: 'soutien', libelle: '', montant: 0, statut: 'promesse' };
  depenseForm: Depense = { edition_id: 4, categorie: 'divers', libelle: '', montant_prevu: 0, statut: 'prevu' };
  editingEntreeId: number | null = null;
  editingDepenseId: number | null = null;

  // Auth
  isAuthenticated = false;
  loginForm = { email: '', password: '' };
  loginError = '';
  loginLoading = false;
  showPassword = false;

  // Toast
  toastMessage = '';
  toastType: 'success' | 'error' = 'success';
  showToastFlag = false;

  readonly CATEGORIES_ENTREES = [
    { value: 'parrain',       label: 'Parrain' },
    { value: 'sponsor',       label: 'Sponsor' },
    { value: 'soutien',       label: 'Lettre de soutien' },
    { value: 'coordination',  label: 'Équipe de coordination' },
    { value: 'autre',         label: 'Autre' },
  ];

  readonly CATEGORIES_DEPENSES = [
    { value: 'prestations',    label: 'Prestations artistiques' },
    { value: 'photo_video',    label: 'Photo / Vidéo' },
    { value: 'trophees',       label: 'Trophées & Médailles' },
    { value: 'restauration',   label: 'Restauration & Cocktail' },
    { value: 'impression',     label: 'Impression & Tableaux' },
    { value: 'transport',      label: 'Transport' },
    { value: 'logistique',     label: 'Logistique & Salle' },
    { value: 'prix_financiers',label: 'Prix financiers' },
    { value: 'divers',         label: 'Divers' },
  ];

  constructor(
    private http: HttpClient,
    private cp2iApi: Cp2iApiService,
    private router: Router,
    private cdr: ChangeDetectorRef
  ) {}

  ngOnInit() {
    this.checkAuth();
  }

  checkAuth() {
    if (this.cp2iApi.isAuthenticated() && this.cp2iApi.getCurrentUser()?.role === 'admin') {
      this.isAuthenticated = true;
      this.loadEditions();
    } else {
      this.isAuthenticated = false;
    }
  }

  doLogin() {
    this.loginError = '';
    if (!this.loginForm.email || !this.loginForm.password) {
      this.loginError = 'Veuillez remplir tous les champs.'; return;
    }
    this.loginLoading = true;
    this.cp2iApi.login(this.loginForm).subscribe({
      next: (res: AuthResponse) => {
        if (res.user.role !== 'admin') {
          this.loginError = 'Accès réservé aux administrateurs CP2i.';
          this.loginLoading = false; return;
        }
        this.cp2iApi.setAuthData(res.token, res.user);
        this.isAuthenticated = true;
        this.loginLoading = false;
        this.loadEditions();
      },
      error: (err) => {
        this.loginError = err.error?.error || 'Email ou mot de passe incorrect.';
        this.loginLoading = false;
      }
    });
  }

  doLogout() {
    this.cp2iApi.logout();
    this.isAuthenticated = false;
    this.loginForm = { email: '', password: '' };
  }

  private get baseUrl() { return this.cp2iApi['baseUrl']; }

  private headers() {
    const token = localStorage.getItem('cp2i_token');
    return { 'Content-Type': 'application/json', 'Authorization': token ? `Bearer ${token}` : '' };
  }

  loadEditions() {
    this.cp2iApi.getEditions().subscribe({
      next: (data) => {
        this.editions = data.editions || [];
        this.editionActive = this.editions.find((e: any) => e.is_active) || this.editions[this.editions.length - 1];
        this.loadAll();
      },
      error: () => {
        this.editionActive = { id: 2, numero: 4 };
        this.loadAll();
      }
    });
  }

  loadAll() {
    this.loadDashboard();
    this.loadEntrees();
    this.loadDepenses();
  }

  loadDashboard() {
    const edId = this.editionActive?.numero ?? '';
    this.http.get(`${this.baseUrl}/cp2i-finance.php?action=dashboard&edition_id=${edId}`, { headers: this.headers() }).subscribe({
      next: (data: any) => {
        if (data.success) {
          this.kpis = data.kpis;
          this.entreesParCategorie = data.entrees_par_categorie || [];
          this.depensesParCategorie = data.depenses_par_categorie || [];
          this.cdr.detectChanges();
        }
      },
      error: () => this.toast('Erreur chargement tableau de bord', 'error')
    });
  }

  loadEntrees() {
    const edId = this.editionActive?.numero ?? '';
    this.http.get(`${this.baseUrl}/cp2i-finance.php?action=entrees&edition_id=${edId}`, { headers: this.headers() }).subscribe({
      next: (data: any) => { if (data.success) this.entrees = data.entrees; }
    });
  }

  loadDepenses() {
    const edId = this.editionActive?.numero ?? '';
    this.http.get(`${this.baseUrl}/cp2i-finance.php?action=depenses&edition_id=${edId}`, { headers: this.headers() }).subscribe({
      next: (data: any) => { if (data.success) this.depenses = data.depenses; }
    });
  }

  switchEdition(edition: any) {
    this.editionActive = edition;
    this.loadAll();
  }

  // ─── ENTRÉES ────────────────────────────────────────────────────────────────
  openEntreeModal(entree?: Entree) {
    if (entree) {
      this.entreeForm = { ...entree };
      this.editingEntreeId = entree.id!;
    } else {
      this.entreeForm = this.emptyEntree();
      this.editingEntreeId = null;
    }
    this.showEntreeModal = true;
  }

  saveEntree() {
    if (!this.entreeForm.libelle || !this.entreeForm.montant) {
      this.toast('Libellé et montant requis', 'error'); return;
    }
    this.entreeForm.edition_id = this.editionActive?.numero ?? 4;
    const url = this.editingEntreeId
      ? `${this.baseUrl}/cp2i-finance.php?action=entree&id=${this.editingEntreeId}`
      : `${this.baseUrl}/cp2i-finance.php?action=entree`;
    const req$ = this.editingEntreeId
      ? this.http.put(url, this.entreeForm, { headers: this.headers() })
      : this.http.post(url, this.entreeForm, { headers: this.headers() });
    req$.subscribe({
      next: (res: any) => {
        if (res.success) {
          this.toast(this.editingEntreeId ? 'Entrée mise à jour' : 'Entrée ajoutée', 'success');
          this.showEntreeModal = false;
          this.loadAll();
        } else this.toast(res.error || 'Erreur', 'error');
      },
      error: () => this.toast('Erreur lors de la sauvegarde', 'error')
    });
  }

  // ─── DÉPENSES ───────────────────────────────────────────────────────────────
  openDepenseModal(depense?: Depense) {
    if (depense) {
      this.depenseForm = { ...depense };
      this.editingDepenseId = depense.id!;
    } else {
      this.depenseForm = this.emptyDepense();
      this.editingDepenseId = null;
    }
    this.showDepenseModal = true;
  }

  saveDepense() {
    if (!this.depenseForm.libelle || !this.depenseForm.montant_prevu) {
      this.toast('Libellé et montant prévu requis', 'error'); return;
    }
    this.depenseForm.edition_id = this.editionActive?.numero ?? 4;
    const url = this.editingDepenseId
      ? `${this.baseUrl}/cp2i-finance.php?action=depense&id=${this.editingDepenseId}`
      : `${this.baseUrl}/cp2i-finance.php?action=depense`;
    const req$ = this.editingDepenseId
      ? this.http.put(url, this.depenseForm, { headers: this.headers() })
      : this.http.post(url, this.depenseForm, { headers: this.headers() });
    req$.subscribe({
      next: (res: any) => {
        if (res.success) {
          this.toast(this.editingDepenseId ? 'Dépense mise à jour' : 'Dépense ajoutée', 'success');
          this.showDepenseModal = false;
          this.loadAll();
        } else this.toast(res.error || 'Erreur', 'error');
      },
      error: () => this.toast('Erreur lors de la sauvegarde', 'error')
    });
  }

  // ─── SUPPRESSION ────────────────────────────────────────────────────────────
  confirmDelete(type: 'entree' | 'depense', id: number) {
    this.deleteTarget = { type, id };
    this.showDeleteModal = true;
  }

  doDelete() {
    if (!this.deleteTarget) return;
    const { type, id } = this.deleteTarget;
    const action = type === 'entree' ? 'entree' : 'depense';
    this.http.delete(`${this.baseUrl}/cp2i-finance.php?action=${action}&id=${id}`, { headers: this.headers() }).subscribe({
      next: (res: any) => {
        if (res.success) {
          this.toast('Supprimé avec succès', 'success');
          this.showDeleteModal = false;
          this.deleteTarget = null;
          this.loadAll();
        }
      },
      error: () => this.toast('Erreur lors de la suppression', 'error')
    });
  }

  // ─── FILTRES ────────────────────────────────────────────────────────────────
  get filteredEntrees(): Entree[] {
    return this.entrees.filter(e => {
      const matchStatut = this.filtreStatutEntree === 'all' || e.statut === this.filtreStatutEntree;
      const matchCat = this.filtreCategorieEntree === 'all' || e.categorie === this.filtreCategorieEntree;
      const matchSearch = !this.searchTerm || e.libelle.toLowerCase().includes(this.searchTerm.toLowerCase());
      return matchStatut && matchCat && matchSearch;
    });
  }

  get filteredDepenses(): Depense[] {
    return this.depenses.filter(d => {
      const matchStatut = this.filtreStatutDepense === 'all' || d.statut === this.filtreStatutDepense;
      const matchCat = this.filtreCategorieDepense === 'all' || d.categorie === this.filtreCategorieDepense;
      const matchSearch = !this.searchTerm || d.libelle.toLowerCase().includes(this.searchTerm.toLowerCase());
      return matchStatut && matchCat && matchSearch;
    });
  }

  // ─── HELPERS ────────────────────────────────────────────────────────────────
  formatMontant(v: number | string): string {
    const n = typeof v === 'string' ? parseFloat(v) : v;
    if (!n && n !== 0) return '—';
    return new Intl.NumberFormat('fr-FR').format(n) + ' FCFA';
  }

  getCategorieLabel(value: string, type: 'entree' | 'depense'): string {
    const list = type === 'entree' ? this.CATEGORIES_ENTREES : this.CATEGORIES_DEPENSES;
    return list.find(c => c.value === value)?.label ?? value;
  }

  getStatutClass(statut: string): string {
    const map: any = {
      encaisse: 'badge-success', promesse: 'badge-warning', annule: 'badge-danger',
      paye: 'badge-success', prevu: 'badge-info'
    };
    return map[statut] ?? 'badge-secondary';
  }

  getStatutLabel(statut: string): string {
    const map: any = {
      encaisse: 'Encaissé', promesse: 'Promesse', annule: 'Annulé',
      paye: 'Payé', prevu: 'Prévu'
    };
    return map[statut] ?? statut;
  }

  get tdrDepenses(): Depense[] {
    return this.depenses;
  }

  get tdrTotal(): number {
    return this.depenses.reduce((s, d) => s + +d.montant_prevu, 0);
  }

  get totalEntreesEncaissees(): number {
    return this.filteredEntrees.filter(e => e.statut === 'encaisse').reduce((s, e) => s + +e.montant, 0);
  }

  get totalDepensesReelles(): number {
    return this.filteredDepenses.filter(d => d.statut === 'paye').reduce((s, d) => s + +(d.montant_reel ?? d.montant_prevu), 0);
  }

  get totalDepensesPrevues(): number {
    return this.filteredDepenses.reduce((s, d) => s + +d.montant_prevu, 0);
  }

  get ecartBudget(): number {
    const prevu = this.filteredDepenses.reduce((s, d) => s + +d.montant_prevu, 0);
    return prevu - this.totalDepensesReelles;
  }

  private emptyEntree(): Entree {
    return { edition_id: this.editionActive?.numero ?? 4, categorie: 'soutien', libelle: '', montant: 0, statut: 'promesse' };
  }

  private emptyDepense(): Depense {
    return { edition_id: this.editionActive?.numero ?? 4, categorie: 'divers', libelle: '', montant_prevu: 0, statut: 'prevu' };
  }

  toast(msg: string, type: 'success' | 'error') {
    this.toastMessage = msg;
    this.toastType = type;
    this.showToastFlag = true;
    setTimeout(() => { this.showToastFlag = false; this.cdr.detectChanges(); }, 4000);
  }

  exportCSV() {
    const rows = [
      ['Type', 'Catégorie', 'Libellé', 'Montant prévu', 'Montant réel', 'Statut', 'Date'],
      ...this.entrees.map(e => ['Entrée', this.getCategorieLabel(e.categorie, 'entree'), e.libelle, e.montant, '', e.statut, e.date_entree ?? '']),
      ...this.depenses.map(d => ['Dépense', this.getCategorieLabel(d.categorie, 'depense'), d.libelle, d.montant_prevu, d.montant_reel ?? '', d.statut, d.date_depense ?? ''])
    ];
    const csv = '\uFEFF' + rows.map(r => r.join(';')).join('\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `finance_cp2i_edition${this.editionActive?.numero ?? ''}_${new Date().toISOString().split('T')[0]}.csv`;
    a.click();
    URL.revokeObjectURL(a.href);
    this.toast('Export CSV téléchargé', 'success');
  }
}
