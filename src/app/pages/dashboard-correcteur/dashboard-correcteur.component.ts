import { Component, OnInit, OnDestroy } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterModule, Router } from '@angular/router';
import { FormsModule } from '@angular/forms';
import { Subscription } from 'rxjs';
import { Cp2iApiService, User } from '../../services/cp2i-api.service';
import { NotePipe } from '../../pipes/note.pipe';

@Component({
  selector: 'app-dashboard-correcteur',
  standalone: true,
  imports: [CommonModule, RouterModule, FormsModule, NotePipe],
  templateUrl: './dashboard-correcteur.component.html',
  styleUrls: ['./dashboard-correcteur.component.css', './guide-styles.css']
})
export class DashboardCorrecteurComponent implements OnInit, OnDestroy {
  // Navigation
  currentView = 'textes-assignes';
  mobileMenuOpen = false;
  desktopMenuHidden = false;
  currentUser: User | null = null;
  
  // Multi-éditions
  editions: any[] = [];
  editionActive: any = null;
  showEditionSelector = false;
  
  // Données
  textesAssignes: any[] = [];
  stats = { assignes: 0, corriges: 0, enCours: 0, joursRestants: 0 };
  currentTexte: any = null;
  currentTexteIndex = 0;
  messages: any[] = [];
  historique: any[] = [];
  
  // Évaluation
  evaluationForm = {
    pertinence: 0,
    coherence: 0,
    correction: 0,
    presentation: 0,
    commentaire: '',
    statut: 'en_attente'
  };
  
  // Notifications
  showNotification = false;
  notificationMessage = '';
  notificationType: 'success' | 'error' = 'success';
  
  // Messages
  currentMessageFilter = 'all';

  // Filtres liste textes assignés
  rechercheTexte = '';
  filtreStatut: 'tous' | 'en_attente' | 'corrige' | 'brouillon' = 'tous';
  filtreTheme = '';
  filtreLangue = '';

  private subscriptions: Subscription[] = [];

  constructor(
    private cp2iApi: Cp2iApiService,
    private router: Router
  ) {}

  ngOnInit() {
    if (!this.cp2iApi.isAuthenticated()) {
      this.router.navigate(['/cp2i']);
      return;
    }
    
    this.currentUser = this.cp2iApi.getCurrentUser();
    if (this.currentUser?.role !== 'correcteur') {
      this.router.navigate(['/cp2i']);
      return;
    }
    
    this.loadEditions();
  }

  ngOnDestroy() {
    this.subscriptions.forEach(sub => sub.unsubscribe());
  }

  loadData() {
    this.loadProfile();
    this.loadTextesAssignes();
    this.loadMessages();
    this.loadHistorique();
    this.calculateDeadline();
  }

  loadEditions() {
    this.cp2iApi.getEditions().subscribe({
      next: (data) => {
        if (data.success) {
          this.editions = data.editions || [];
          if (this.editions.length > 1) {
            this.showEditionSelector = true;
          } else {
            this.editionActive = this.editions[0] || null;
            this.loadData();
          }
        } else {
          this.loadData();
        }
      },
      error: () => this.loadData()
    });
  }

  selectEdition(edition: any) {
    this.editionActive = edition;
    this.showEditionSelector = false;
    this.loadData();
  }

  switchEdition(edition: any) {
    if (edition.id === this.editionActive?.id) return;
    this.editionActive = edition;
    this.textesAssignes = [];
    this.messages = [];
    this.historique = [];
    this.loadData();
  }

  loadProfile() {
    this.cp2iApi.getProfile().subscribe({
      next: (data) => {
        if (data.profile) {
          this.currentUser = {
            id: data.profile.id,
            email: data.profile.email,
            nom: data.profile.nom,
            prenom: data.profile.prenom,
            role: data.profile.role
          };
        }
      },
      error: (error) => console.error('Erreur profil:', error)
    });
  }

  loadTextesAssignes() {
    const edNum = this.editionActive?.numero ?? undefined;
    // Mémoriser l'id du texte actuellement affiché avant le rechargement
    const currentId = this.currentTexte?.id ?? null;
    this.cp2iApi.getCorrecteurTexts(edNum).subscribe({
      next: (data) => {
        this.textesAssignes = data.textes || [];
        this.calculerStats();
        if (this.textesAssignes.length > 0) {
          if (currentId !== null) {
            // Retrouver le texte courant par son id dans la liste fraîche
            const refreshed = this.textesAssignes.find(t => t.id === currentId);
            if (refreshed) {
              // Mettre à jour currentTexte avec les données fraîches du serveur
              this.currentTexte = refreshed;
              this.currentTexteIndex = this.textesAssignes.indexOf(refreshed);
              // Recharger le formulaire uniquement si le texte a maintenant corrected_by_me
              // (cas d'une première soumission) ; pour une modification les valeurs du
              // formulaire sont déjà à jour et loadEvaluationForm les écraserait par les
              // mêmes valeurs — on le fait quand même pour synchroniser rawNotes
              this.loadEvaluationForm();
            }
            // Si le texte courant n'est plus dans la liste (cas improbable), ne rien faire
          } else {
            // Pas de texte courant : comportement initial inchangé
            this.currentTexte = this.textesAssignes[0];
            this.loadEvaluationForm();
          }
        }
      },
      error: (error) => {
        console.error('Erreur textes:', error);
        this.textesAssignes = [];
      }
    });
  }

  loadMessages() {
    console.log('Loading correcteur messages...');
    const edNum = this.editionActive?.numero ?? undefined;
    this.cp2iApi.getCorrecteurMessages(edNum).subscribe({
      next: (data) => {
        console.log('Messages received:', data);
        this.messages = data.messages || [];
      },
      error: (error) => {
        console.error('Erreur messages:', error);
        this.messages = [];
      }
    });
  }

  loadHistorique() {
    const edNum = this.editionActive?.numero ?? undefined;
    this.cp2iApi.getCorrecteurHistory(edNum).subscribe({
      next: (data) => {
        this.historique = data.history || [];
      },
      error: (error) => {
        console.error('Erreur historique:', error);
        this.historique = [];
      }
    });
  }

  calculerStats() {
    this.stats.assignes = this.textesAssignes.length;
    // Compter seulement les textes corrigés par CE correcteur
    this.stats.corriges = this.textesAssignes.filter(t => {
      return t.corrected_by_me === true || t.statut === 'corrige';
    }).length;
    this.stats.enCours = this.stats.assignes - this.stats.corriges;
  }

  calculateDeadline() {
    const fin = this.editionActive?.correction_prolongement || this.editionActive?.correction_fin;
    if (!fin) { this.stats.joursRestants = 0; return; }
    const deadline = new Date(fin);
    const today = new Date();
    const diffTime = deadline.getTime() - today.getTime();
    this.stats.joursRestants = Math.max(0, Math.ceil(diffTime / (1000 * 60 * 60 * 24)));
  }

  // Navigation
  setCurrentView(view: string) {
    this.currentView = view;
    // Empêcher toute redirection automatique
    if (typeof window !== 'undefined') {
      window.history.replaceState(null, '', window.location.pathname);
    }
  }

  // Gestion des textes
  selectTexte(texte: any, _indexFiltre: number) {
    this.currentTexte = texte;
    // Stocker l'index dans la liste complète pour que prev/next fonctionnent
    this.currentTexteIndex = this.textesAssignes.indexOf(texte);
    this.loadEvaluationForm();
    this.setCurrentView('interface-correction');
  }

  previousTexte() {
    if (this.currentTexteIndex > 0) {
      this.currentTexteIndex--;
      this.currentTexte = this.textesAssignes[this.currentTexteIndex];
      this.loadEvaluationForm();
    }
  }

  nextTexte() {
    if (this.currentTexteIndex < this.textesAssignes.length - 1) {
      this.currentTexteIndex++;
      this.currentTexte = this.textesAssignes[this.currentTexteIndex];
      this.loadEvaluationForm();
    }
  }

  // Saisies brutes en cours de frappe (string, non encore normalisées)
  private rawNotes: { [field: string]: string } = {
    pertinence: '', coherence: '', correction: '', presentation: ''
  };

  loadEvaluationForm() {
    if (this.currentTexte && this.currentTexte.corrected_by_me) {
      this.evaluationForm = {
        pertinence:   parseFloat(String(this.currentTexte.pertinence))   || 0,
        coherence:    parseFloat(String(this.currentTexte.coherence))    || 0,
        correction:   parseFloat(String(this.currentTexte.correction))   || 0,
        presentation: parseFloat(String(this.currentTexte.presentation)) || 0,
        commentaire: this.currentTexte.commentaire || '',
        statut: this.currentTexte.statut || 'en_attente'
      };
    } else {
      this.evaluationForm = {
        pertinence: 0, coherence: 0, correction: 0, presentation: 0,
        commentaire: '', statut: 'en_attente'
      };
    }
    // Synchroniser les saisies brutes avec les valeurs du modèle
    // pour que les champs s'ouvrent avec le bon affichage (ex. "3,5")
    for (const f of ['pertinence', 'coherence', 'correction', 'presentation'] as const) {
      const v = (this.evaluationForm as any)[f] as number;
      this.rawNotes[f] = this.formatNoteForDisplay(v);
    }
  }

  // Formate un nombre pour l'affichage dans le champ : virgule, sans ".0" inutile
  private formatNoteForDisplay(v: number): string {
    if (v === 0) return '0';
    // Arrondi au 0,5 le plus proche (sécurité)
    const safe = Math.min(5, Math.max(0, Math.round(v * 2) / 2));
    // 4.5 → "4,5" ; 4.0 → "4"
    return safe % 1 === 0 ? String(safe) : String(safe).replace('.', ',');
  }

  // Retourne la valeur à afficher dans le champ (saisie en cours ou valeur formatée)
  noteDisplay(field: string): string {
    // Pendant la frappe on renvoie rawNotes ; si vide on renvoie la valeur formatée
    const raw = this.rawNotes[field];
    if (raw !== '' && raw !== undefined) return raw;
    const v = (this.evaluationForm as any)[field] as number;
    return this.formatNoteForDisplay(v);
  }

  // Appelé à chaque frappe : stocke la saisie brute, met à jour le modèle si parsable
  onNoteChange(field: string, value: string) {
    this.rawNotes[field] = value;
    const normalized = String(value).replace(',', '.');
    const num = parseFloat(normalized);
    if (!isNaN(num)) {
      // Mise à jour du modèle pendant la frappe pour que calculateTotal() soit réactif
      // On ne borne pas encore (l'utilisateur peut être en train de saisir "0,5")
      (this.evaluationForm as any)[field] = num;
    }
    // Si la saisie est vide ou non parsable, on ne touche pas le modèle (reste à 0)
  }

  // Appelé au blur : normalise, borne, formate avec virgule, met à jour champ et modèle
  normalizeNote(field: string, event: any) {
    const raw = String(event.target.value).replace(',', '.');
    const num = parseFloat(raw);

    let clamped: number;
    if (isNaN(num) || event.target.value.trim() === '') {
      clamped = 0;
    } else {
      clamped = Math.min(5, Math.max(0, Math.round(num * 2) / 2));
      if (num > 5) {
        this.showToast('La note maximum est de 5 points par critère', 'error');
      }
    }

    (this.evaluationForm as any)[field] = clamped;
    const display = this.formatNoteForDisplay(clamped);
    this.rawNotes[field] = display;
    // Réécrire le champ avec virgule uniquement au blur (jamais pendant la frappe)
    event.target.value = display;
  }

  calculateTotal(): number {
    const p = (this.evaluationForm.pertinence   as number) || 0;
    const c = (this.evaluationForm.coherence    as number) || 0;
    const r = (this.evaluationForm.correction   as number) || 0;
    const s = (this.evaluationForm.presentation as number) || 0;
    return Math.round((p + c + r + s) * 100) / 100;
  }

  saveDraft() {
    if (!this.currentTexte) return;
    
    const evaluationData = {
      texte_id: this.currentTexte.id,
      pertinence:   parseFloat(String(this.evaluationForm.pertinence))   || 0,
      coherence:    parseFloat(String(this.evaluationForm.coherence))    || 0,
      correction:   parseFloat(String(this.evaluationForm.correction))   || 0,
      presentation: parseFloat(String(this.evaluationForm.presentation)) || 0,
      note: this.calculateTotal(),
      commentaire: this.evaluationForm.commentaire,
      statut: 'brouillon'
    };
    
    this.cp2iApi.saveEvaluation(evaluationData).subscribe({
      next: (response) => {
        this.showToast('Brouillon sauvegardé', 'success');
        this.loadTextesAssignes();
        this.loadHistorique(); // Recharger l'historique
      },
      error: (error) => {
        this.showToast('Erreur lors de la sauvegarde', 'error');
      }
    });
  }

  validateEvaluation() {
    if (!this.currentTexte) return;
    
    if (this.calculateTotal() === 0) {
      this.showToast('Veuillez attribuer des notes', 'error');
      return;
    }
    
    const isModification = this.currentTexte.statut === 'accepte' || this.currentTexte.statut === 'refuse';
    
    const evaluationData = {
      texte_id: this.currentTexte.id,
      pertinence:   parseFloat(String(this.evaluationForm.pertinence))   || 0,
      coherence:    parseFloat(String(this.evaluationForm.coherence))    || 0,
      correction:   parseFloat(String(this.evaluationForm.correction))   || 0,
      presentation: parseFloat(String(this.evaluationForm.presentation)) || 0,
      note: this.calculateTotal(),
      commentaire: this.evaluationForm.commentaire,
      statut: this.calculateTotal() >= 10 ? 'accepte' : 'refuse'
    };
    
    this.cp2iApi.saveEvaluation(evaluationData).subscribe({
      next: (response) => {
        const message = isModification ? 'Note modifiée avec succès' : 'Évaluation validée avec succès';
        this.showToast(message, 'success');
        this.loadTextesAssignes();
        this.loadHistorique(); // Recharger l'historique
        if (!isModification) {
          this.nextTexte();
        }
      },
      error: (error) => {
        this.showToast('Erreur lors de la validation', 'error');
      }
    });
  }

  // Filtres et recherche — liste textes assignés
  getTextesFiltered(): any[] {
    return this.textesAssignes.filter(t => {
      const terme = this.rechercheTexte.trim().toLowerCase();
      const matchRecherche = !terme ||
        (t.titre || '').toLowerCase().includes(terme) ||
        ('cp2i-' + String(t.id).padStart(3, '0')).includes(terme) ||
        ((t.prenom || '') + ' ' + (t.nom || '')).toLowerCase().includes(terme);

      const matchStatut =
        this.filtreStatut === 'tous' ? true :
        this.filtreStatut === 'corrige' ? (t.corrected_by_me === true) :
        this.filtreStatut === 'en_attente' ? (!t.corrected_by_me && t.statut !== 'brouillon') :
        t.statut === this.filtreStatut;

      const matchTheme  = !this.filtreTheme  || t.theme  === this.filtreTheme;
      const matchLangue = !this.filtreLangue || t.langue === this.filtreLangue;

      return matchRecherche && matchStatut && matchTheme && matchLangue;
    });
  }

  getThemesUniques(): string[] {
    return [...new Set(
      this.textesAssignes.map(t => t.theme).filter(Boolean)
    )].sort() as string[];
  }

  resetFiltres() {
    this.rechercheTexte = '';
    this.filtreStatut   = 'tous';
    this.filtreTheme    = '';
    this.filtreLangue   = '';
  }

  // Utilitaires
  getStatusLabel(status: string): string {
    const labels = {
      'en_attente': 'À corriger',
      'corrige': 'Corrigé',
      'brouillon': 'Brouillon',
      'accepte': 'Admis (≥10/20)',
      'refuse': 'Non admis (<10/20)'
    };
    return labels[status as keyof typeof labels] || status;
  }

  getStatusClass(status: string): string {
    return `status-${status}`;
  }

  showToast(message: string, type: 'success' | 'error') {
    this.notificationMessage = message;
    this.notificationType = type;
    this.showNotification = true;
    
    setTimeout(() => {
      this.showNotification = false;
    }, 4000);
  }

  toggleMobileMenu() {
    this.mobileMenuOpen = !this.mobileMenuOpen;
  }

  closeMobileMenuOnLeave() {
    if (window.innerWidth <= 768) {
      this.mobileMenuOpen = false;
    }
  }

  logout() {
    this.cp2iApi.logout();
    this.router.navigate(['/cp2i']);
  }

  getUnreadMessagesCount(): number {
    return this.messages.filter(m => !m.read_at).length;
  }

  readMessage(message: any) {
    if (!message.read_at) {
      this.cp2iApi.markMessageAsRead(message.id).subscribe({
        next: () => {
          message.read_at = new Date().toISOString();
        },
        error: (error) => console.error('Erreur marquage lu:', error)
      });
    }
  }

  copyText() {
    if (!this.currentTexte) return;
    
    navigator.clipboard.writeText(this.currentTexte.contenu).then(() => {
      this.showToast('Texte copié dans le presse-papiers', 'success');
    }).catch(() => {
      this.showToast('Erreur lors de la copie', 'error');
    });
  }

  downloadWord() {
    if (!this.currentTexte) return;
    
    const htmlContent = `
      <html>
        <head>
          <meta charset="UTF-8">
          <style>
            body { font-family: 'Inter', Arial, sans-serif; font-size: 14pt; line-height: 1.8; margin: 20px; }
            .header { margin-bottom: 30px; border-bottom: 2px solid #333; padding-bottom: 15px; }
            .info { margin: 5px 0; font-weight: bold; }
            .content { margin-top: 20px; white-space: pre-line; font-family: 'Inter', Arial, sans-serif; }
          </style>
        </head>
        <body>
          <div class="header">
            <div class="info">Titre: ${this.currentTexte.titre}</div>
            <div class="info">Identifiant: CP2i-${this.currentTexte.id.toString().padStart(3, '0')}</div>
            <div class="info">Thème: ${this.getThemeLabel(this.currentTexte.theme)}</div>
            <div class="info">Langue: ${this.currentTexte.langue}</div>
            <div class="info">Date de soumission: ${new Date(this.currentTexte.created_at).toLocaleDateString('fr-FR')}</div>
          </div>
          <div class="content">${this.currentTexte.contenu.replace(/\n/g, '<br>')}</div>
        </body>
      </html>
    `;
    
    const blob = new Blob([htmlContent], { type: 'application/msword;charset=utf-8' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `CP2i-${this.currentTexte.id.toString().padStart(3, '0')}.doc`;
    a.click();
    window.URL.revokeObjectURL(url);
    
    this.showToast('Téléchargement lancé', 'success');
  }

  // Méthodes pour la gestion des messages
  getFilteredMessages(): any[] {
    if (this.currentMessageFilter === 'unread') {
      return this.messages.filter(m => !m.read_at);
    } else if (this.currentMessageFilter === 'read') {
      return this.messages.filter(m => m.read_at);
    }
    return this.messages;
  }

  toggleMessageExpansion(message: any) {
    message.expanded = !message.expanded;
    if (message.expanded && !message.read_at) {
      this.markAsRead(message);
    }
  }

  markAsRead(message: any, event?: Event) {
    if (event) {
      event.stopPropagation();
    }
    
    if (!message.read_at) {
      this.cp2iApi.markMessageAsRead(message.id).subscribe({
        next: () => {
          message.read_at = new Date().toISOString();
          this.showToast('Message marqué comme lu', 'success');
        },
        error: (error) => {
          console.error('Erreur marquage lu:', error);
          this.showToast('Erreur lors du marquage', 'error');
        }
      });
    }
  }

  getThemeLabel(theme: string): string {
    const themes = {
      'patriotisme': 'Patriotisme',
      'justice_dignite': 'Justice et dignité',
      'beaute_africaine': 'Beauté Africaine',
      'jeunesse_responsable': 'Jeunesse responsable',
      'emprise_ecrans': 'Sous l\'emprise des écrans'
    };
    return themes[theme as keyof typeof themes] || theme || 'Non spécifié';
  }
}