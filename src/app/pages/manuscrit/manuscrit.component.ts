import { Component, OnInit, Input } from '@angular/core';
import { CommonModule } from '@angular/common';
import { Cp2iApiService } from '../../services/cp2i-api.service';

interface ThemeSummary {
  theme: string;
  label: string;
  count: number;
  auteurs: string[];
}

interface ManuscritPreview {
  success: boolean;
  total_textes: number;
  themes: ThemeSummary[];
  titre_recueil: string;
  sous_titre: string;
  edition: string;
}

@Component({
  selector: 'app-manuscrit',
  standalone: true,
  imports: [CommonModule],
  template: `
    <div class="manuscrit-container">

      <!-- En-tête -->
      <div class="manuscrit-header">
        <div class="header-content">
          <div class="header-icon">
            <i class="fas fa-book-open"></i>
          </div>
          <div class="header-text">
            <h2>Manuscrit du Recueil</h2>
            <p class="edition-label">4<sup>e</sup> Édition CP2i — 2026</p>
          </div>
        </div>
        <div class="header-actions">
          <button class="btn-refresh" (click)="loadPreview()" [disabled]="loading">
            <i class="fas fa-sync" [class.fa-spin]="loading"></i>
            Actualiser
          </button>
          <button class="btn-download" (click)="downloadManuscrit()" [disabled]="downloading || !preview">
            <i class="fas fa-file-word"></i>
            {{ downloading ? 'Génération...' : 'Télécharger le Manuscrit (.rtf)' }}
          </button>
        </div>
      </div>

      <!-- Bandeau titre du recueil -->
      <div class="recueil-banner" *ngIf="preview">
        <div class="recueil-title">{{ preview.titre_recueil }}</div>
        <div class="recueil-subtitle">{{ preview.sous_titre }}</div>
        <div class="recueil-meta">
          <span><i class="fas fa-feather-alt"></i> {{ preview.total_textes }} poèmes</span>
          <span><i class="fas fa-layer-group"></i> {{ preview.themes.length }} chapitres</span>
          <span><i class="fas fa-robot"></i> Thème : L'humain face à l'IA</span>
        </div>
      </div>

      <!-- Chargement -->
      <div class="loading-state" *ngIf="loading">
        <i class="fas fa-spinner fa-spin"></i>
        <p>Chargement des textes de la 4<sup>e</sup> édition...</p>
      </div>

      <!-- Erreur -->
      <div class="error-state" *ngIf="error && !loading">
        <i class="fas fa-exclamation-triangle"></i>
        <p>{{ error }}</p>
        <button class="btn-refresh" (click)="loadPreview()">Réessayer</button>
      </div>

      <!-- Aucun texte -->
      <div class="empty-state" *ngIf="!loading && !error && preview && preview.total_textes === 0">
        <i class="fas fa-book"></i>
        <h3>Aucun texte soumis pour la 4<sup>e</sup> édition</h3>
        <p>Les textes apparaîtront ici une fois soumis par les participants.</p>
      </div>

      <!-- Aperçu du sommaire -->
      <div class="sommaire-preview" *ngIf="!loading && preview && preview.total_textes > 0">
        <div class="sommaire-header">
          <h3><i class="fas fa-list-ul"></i> Aperçu du Sommaire</h3>
          <p class="sommaire-note">
            <i class="fas fa-info-circle"></i>
            Textes classés par thème (chapitre), puis par ordre alphabétique du NOM de l'auteur.
            Chaque poème sera sur sa propre page dans le document final.
          </p>
        </div>

        <div class="themes-list">
          <div class="theme-block" *ngFor="let theme of preview.themes; let i = index">
            <div class="theme-header" (click)="toggleTheme(i)">
              <div class="theme-left">
                <span class="theme-number">Chapitre {{ i + 1 }}</span>
                <span class="theme-label">{{ theme.label | uppercase }}</span>
              </div>
              <div class="theme-right">
                <span class="theme-count">{{ theme.count }} poème{{ theme.count > 1 ? 's' : '' }}</span>
                <i class="fas" [class.fa-chevron-down]="!themeExpanded[i]" [class.fa-chevron-up]="themeExpanded[i]"></i>
              </div>
            </div>

            <div class="theme-auteurs" *ngIf="themeExpanded[i]">
              <div class="auteur-item" *ngFor="let auteur of theme.auteurs; let j = index">
                <span class="auteur-num">{{ j + 1 }}.</span>
                <span class="auteur-name">{{ auteur }}</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Structure du document -->
        <div class="document-structure">
          <h3><i class="fas fa-file-alt"></i> Structure du document Word</h3>
          <div class="structure-steps">
            <div class="step">
              <div class="step-icon cover"><i class="fas fa-image"></i></div>
              <div class="step-text">
                <strong>Page 1 — Couverture</strong>
                <span>Titre, édition, logo Penccum Ndongo & Ganndàl Afrik</span>
              </div>
            </div>
            <div class="step">
              <div class="step-icon back"><i class="fas fa-align-left"></i></div>
              <div class="step-text">
                <strong>Page 2 — Quatrième de couverture</strong>
                <span>Présentation du recueil et de la démarche éditoriale</span>
              </div>
            </div>
            <div class="step">
              <div class="step-icon toc"><i class="fas fa-list"></i></div>
              <div class="step-text">
                <strong>Page 3 — Sommaire</strong>
                <span>Tous les thèmes et auteurs avec leurs titres</span>
              </div>
            </div>
            <div class="step" *ngFor="let theme of preview.themes; let i = index">
              <div class="step-icon chapter"><i class="fas fa-bookmark"></i></div>
              <div class="step-text">
                <strong>Chapitre {{ i + 1 }} — {{ theme.label }}</strong>
                <span>{{ theme.count }} poème{{ theme.count > 1 ? 's' : '' }}, 1 page par poème</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Note éditoriale -->
        <div class="editorial-note">
          <i class="fas fa-pen-nib"></i>
          <div>
            <strong>Note éditoriale :</strong>
            Le manuscrit généré est au format <strong>.RTF</strong> (Rich Text Format), 
            compatible avec Microsoft Word, LibreOffice Writer et Google Docs. 
            Les textes en arabe sont positionnés de droite à gauche. 
            Après téléchargement, vous pouvez effectuer les corrections orthographiques 
            manuellement avant envoi à la maison d'édition.
          </div>
        </div>
      </div>
    </div>
  `,
  styles: [`
    .manuscrit-container {
      padding: 0;
      font-family: 'Segoe UI', sans-serif;
    }

    .manuscrit-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 24px 0 20px;
      border-bottom: 2px solid #f0f0f0;
      flex-wrap: wrap;
      gap: 16px;
    }

    .header-content {
      display: flex;
      align-items: center;
      gap: 16px;
    }

    .header-icon {
      width: 52px;
      height: 52px;
      background: linear-gradient(135deg, #FF7F1A, #e06000);
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      font-size: 22px;
    }

    .header-text h2 {
      margin: 0 0 4px;
      font-size: 22px;
      color: #1a1a2e;
    }

    .edition-label {
      margin: 0;
      color: #FF7F1A;
      font-weight: 600;
      font-size: 14px;
    }

    .header-actions {
      display: flex;
      gap: 12px;
      flex-wrap: wrap;
    }

    .btn-refresh {
      padding: 10px 18px;
      border: 2px solid #dee2e6;
      background: white;
      border-radius: 8px;
      cursor: pointer;
      font-size: 14px;
      color: #495057;
      display: flex;
      align-items: center;
      gap: 8px;
      transition: all 0.2s;
    }

    .btn-refresh:hover:not(:disabled) {
      border-color: #FF7F1A;
      color: #FF7F1A;
    }

    .btn-download {
      padding: 10px 22px;
      background: linear-gradient(135deg, #FF7F1A, #e06000);
      color: white;
      border: none;
      border-radius: 8px;
      cursor: pointer;
      font-size: 14px;
      font-weight: 600;
      display: flex;
      align-items: center;
      gap: 8px;
      transition: all 0.2s;
      box-shadow: 0 2px 8px rgba(255,127,26,0.3);
    }

    .btn-download:hover:not(:disabled) {
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(255,127,26,0.4);
    }

    .btn-download:disabled, .btn-refresh:disabled {
      opacity: 0.6;
      cursor: not-allowed;
    }

    .recueil-banner {
      background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
      color: white;
      padding: 32px;
      border-radius: 12px;
      margin: 24px 0;
      text-align: center;
    }

    .recueil-title {
      font-size: 36px;
      font-weight: 800;
      color: #FF7F1A;
      letter-spacing: 3px;
      margin-bottom: 8px;
    }

    .recueil-subtitle {
      font-size: 16px;
      color: #adb5bd;
      font-style: italic;
      margin-bottom: 20px;
    }

    .recueil-meta {
      display: flex;
      justify-content: center;
      gap: 32px;
      flex-wrap: wrap;
    }

    .recueil-meta span {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 14px;
      color: #ced4da;
    }

    .recueil-meta i {
      color: #FF7F1A;
    }

    .loading-state, .error-state, .empty-state {
      text-align: center;
      padding: 60px 20px;
      color: #6c757d;
    }

    .loading-state i, .error-state i, .empty-state i {
      font-size: 48px;
      margin-bottom: 16px;
      display: block;
    }

    .error-state i { color: #dc3545; }
    .empty-state i { color: #adb5bd; }

    .sommaire-header {
      margin-bottom: 24px;
    }

    .sommaire-header h3 {
      font-size: 18px;
      color: #1a1a2e;
      margin-bottom: 8px;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .sommaire-header h3 i { color: #FF7F1A; }

    .sommaire-note {
      background: #fff8f0;
      border-left: 3px solid #FF7F1A;
      padding: 10px 14px;
      border-radius: 0 6px 6px 0;
      font-size: 13px;
      color: #6c757d;
      display: flex;
      align-items: flex-start;
      gap: 8px;
    }

    .themes-list {
      display: flex;
      flex-direction: column;
      gap: 8px;
      margin-bottom: 32px;
    }

    .theme-block {
      border: 1px solid #e9ecef;
      border-radius: 10px;
      overflow: hidden;
    }

    .theme-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 14px 18px;
      background: #f8f9fa;
      cursor: pointer;
      transition: background 0.2s;
    }

    .theme-header:hover { background: #fff3e8; }

    .theme-left {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .theme-number {
      font-size: 11px;
      font-weight: 700;
      color: #FF7F1A;
      background: #fff3e8;
      padding: 3px 8px;
      border-radius: 4px;
      text-transform: uppercase;
    }

    .theme-label {
      font-weight: 700;
      color: #1a1a2e;
      font-size: 15px;
      letter-spacing: 0.5px;
    }

    .theme-right {
      display: flex;
      align-items: center;
      gap: 12px;
      color: #6c757d;
      font-size: 13px;
    }

    .theme-count {
      background: #e9ecef;
      padding: 3px 10px;
      border-radius: 12px;
      font-weight: 600;
    }

    .theme-auteurs {
      padding: 12px 18px;
      background: white;
      border-top: 1px solid #e9ecef;
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
      gap: 6px;
    }

    .auteur-item {
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 6px 10px;
      border-radius: 6px;
      background: #f8f9fa;
      font-size: 13px;
    }

    .auteur-num {
      color: #FF7F1A;
      font-weight: 700;
      min-width: 20px;
    }

    .auteur-name {
      color: #343a40;
    }

    .document-structure {
      margin: 32px 0;
    }

    .document-structure h3 {
      font-size: 18px;
      color: #1a1a2e;
      margin-bottom: 16px;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .document-structure h3 i { color: #FF7F1A; }

    .structure-steps {
      display: flex;
      flex-direction: column;
      gap: 0;
      border-left: 3px solid #FF7F1A;
      padding-left: 0;
      margin-left: 20px;
    }

    .step {
      display: flex;
      align-items: flex-start;
      gap: 16px;
      padding: 12px 16px;
      position: relative;
      margin-left: -20px;
    }

    .step::before {
      content: '';
      position: absolute;
      left: -5px;
      top: 50%;
      transform: translateY(-50%);
      width: 10px;
      height: 10px;
      background: #FF7F1A;
      border-radius: 50%;
    }

    .step-icon {
      width: 36px;
      height: 36px;
      border-radius: 8px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      font-size: 14px;
      flex-shrink: 0;
    }

    .step-icon.cover   { background: #6f42c1; }
    .step-icon.back    { background: #20c997; }
    .step-icon.toc     { background: #0d6efd; }
    .step-icon.chapter { background: #FF7F1A; }

    .step-text {
      display: flex;
      flex-direction: column;
      gap: 2px;
    }

    .step-text strong {
      font-size: 14px;
      color: #1a1a2e;
    }

    .step-text span {
      font-size: 12px;
      color: #6c757d;
    }

    .editorial-note {
      display: flex;
      align-items: flex-start;
      gap: 14px;
      background: #e8f4fd;
      border: 1px solid #bee5eb;
      border-radius: 10px;
      padding: 16px 20px;
      font-size: 13px;
      color: #0c5460;
      margin-top: 24px;
    }

    .editorial-note i {
      font-size: 20px;
      color: #17a2b8;
      flex-shrink: 0;
      margin-top: 2px;
    }
  `]
})
export class ManuscritComponent implements OnInit {
  @Input() editionId: number = 4;

  preview: ManuscritPreview | null = null;
  loading = false;
  downloading = false;
  error = '';
  themeExpanded: boolean[] = [];

  constructor(
    private cp2iApi: Cp2iApiService
  ) {}

  ngOnInit() {
    this.loadPreview();
  }

  loadPreview() {
    this.loading = true;
    this.error = '';
    this.cp2iApi.getManuscritPreview().subscribe({
      next: (data) => {
        this.preview = data;
        this.themeExpanded = new Array(data.themes?.length || 0).fill(false);
        this.loading = false;
      },
      error: (err) => {
        console.error('Manuscrit preview error:', err);
        this.error = 'Impossible de charger les données du manuscrit. Vérifiez la connexion au serveur.';
        this.loading = false;
      }
    });
  }

  toggleTheme(index: number) {
    this.themeExpanded[index] = !this.themeExpanded[index];
  }

  downloadManuscrit() {
    this.downloading = true;
    const token = this.cp2iApi.getAuthToken();
    const url = this.cp2iApi.getManuscritUrl();

    fetch(url, {
      method: 'GET',
      headers: { 'Authorization': token ? `Bearer ${token}` : '' }
    })
    .then(response => {
      if (!response.ok) throw new Error('Erreur serveur ' + response.status);
      return response.blob();
    })
    .then(blob => {
      const link = document.createElement('a');
      link.href = URL.createObjectURL(blob);
      link.download = 'Manuscrit_Ames_Numeriques_CP2i_4e_Edition.rtf';
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      URL.revokeObjectURL(link.href);
      this.downloading = false;
    })
    .catch((err) => {
      console.error('Download error:', err);
      this.error = 'Erreur lors de la génération du manuscrit : ' + err.message;
      this.downloading = false;
    });
  }
}
