import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { ReactiveFormsModule, FormBuilder, FormGroup, Validators, AbstractControl } from '@angular/forms';
import { HttpClient } from '@angular/common/http';
import { environment } from '../../../environments/environment';

@Component({
  selector: 'app-confirmation-ceremonie',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule],
  template: `
    <div class="cc-page">

      <!-- Bandeau hero -->
      <div class="cc-hero">
        <div class="cc-hero-content">
          <div class="cc-logo-wrap">
            <img src="assets/images/logo-penccum-ndongo.png" alt="Penccum Ndongo"
                 onerror="this.style.display='none'" class="cc-logo">
          </div>
          <div class="cc-badge">
            <i class="fas fa-award"></i>
            <span>4<sup>e</sup> Édition CP2i — 2026</span>
          </div>
          <h1 class="cc-title">Cérémonie de Remise des Prix</h1>
          <div class="cc-event-info">
            <div class="cc-event-item">
              <i class="fas fa-calendar-alt"></i>
              <span>Dimanche 27 décembre 2026 — 09h00</span>
            </div>
            <div class="cc-event-item">
              <i class="fas fa-map-marker-alt"></i>
              <span>Maison de l'Île de Saint-Louis</span>
            </div>
          </div>
          <p class="cc-subtitle">
            Confirmez votre présence pour que nous puissions préparer votre
            <strong>attestation de participation</strong> dans les meilleures conditions.
          </p>
        </div>
      </div>

      <div class="cc-container">

        <!-- Étape 1 : vérification email -->
        <div class="cc-card" *ngIf="step === 'email'">
          <div class="cc-card-header">
            <div class="cc-step-badge">1 / 2</div>
            <h2>Identifiez-vous</h2>
            <p>Saisissez l'adresse email avec laquelle vous vous êtes inscrit(e) au CP2i.</p>
          </div>
          <form [formGroup]="emailForm" (ngSubmit)="verifierEmail()" class="cc-form">
            <div class="cc-field">
              <label for="email">
                <i class="fas fa-envelope"></i> Adresse email *
              </label>
              <input id="email" type="email" formControlName="email"
                     placeholder="votre.email@exemple.com"
                     [class.invalid]="emailForm.get('email')?.touched && emailForm.get('email')?.invalid">
              <div class="cc-error" *ngIf="emailForm.get('email')?.touched && emailForm.get('email')?.invalid">
                Veuillez saisir une adresse email valide.
              </div>
            </div>
            <div class="cc-error-box" *ngIf="emailError">
              <i class="fas fa-exclamation-circle"></i> {{ emailError }}
            </div>
            <button type="submit" class="cc-btn-primary" [disabled]="emailLoading">
              <span *ngIf="!emailLoading"><i class="fas fa-arrow-right"></i> Continuer</span>
              <span *ngIf="emailLoading"><i class="fas fa-spinner fa-spin"></i> Vérification…</span>
            </button>
          </form>
        </div>

        <!-- Étape 2 : formulaire principal -->
        <div class="cc-card" *ngIf="step === 'form'">
          <div class="cc-card-header">
            <div class="cc-step-badge">2 / 2</div>
            <h2>Votre confirmation</h2>
            <div class="cc-email-badge">
              <i class="fas fa-check-circle"></i>
              <span>{{ emailForm.get('email')?.value }}</span>
              <button type="button" class="cc-change-email" (click)="changerEmail()">
                <i class="fas fa-edit"></i> Modifier
              </button>
            </div>
          </div>

          <form [formGroup]="confirmForm" (ngSubmit)="soumettre()" class="cc-form">

            <!-- Infos personnelles -->
            <div class="cc-section-title">
              <i class="fas fa-user"></i> Vos informations
            </div>

            <div class="cc-row">
              <div class="cc-field">
                <label for="prenom"><i class="fas fa-id-card"></i> Prénom *</label>
                <input id="prenom" type="text" formControlName="prenom" placeholder="Votre prénom"
                       [class.invalid]="f['prenom'].touched && f['prenom'].invalid">
                <div class="cc-error" *ngIf="f['prenom'].touched && f['prenom'].invalid">Prénom requis.</div>
              </div>
              <div class="cc-field">
                <label for="nom"><i class="fas fa-id-card"></i> Nom *</label>
                <input id="nom" type="text" formControlName="nom" placeholder="Votre nom"
                       [class.invalid]="f['nom'].touched && f['nom'].invalid">
                <div class="cc-error" *ngIf="f['nom'].touched && f['nom'].invalid">Nom requis.</div>
              </div>
            </div>

            <div class="cc-row">
              <div class="cc-field">
                <label for="telephone"><i class="fas fa-phone"></i> Téléphone *</label>
                <input id="telephone" type="tel" formControlName="telephone" placeholder="77 000 00 00"
                       [class.invalid]="f['telephone'].touched && f['telephone'].invalid">
                <div class="cc-error" *ngIf="f['telephone'].touched && f['telephone'].invalid">Téléphone requis.</div>
              </div>
              <div class="cc-field">
                <label for="whatsapp"><i class="fab fa-whatsapp"></i> WhatsApp <span class="cc-optional">(optionnel)</span></label>
                <input id="whatsapp" type="tel" formControlName="whatsapp" placeholder="77 000 00 00 (si différent)">
              </div>
            </div>

            <!-- Présence -->
            <div class="cc-section-title">
              <i class="fas fa-calendar-check"></i> Serez-vous présent(e) ?
            </div>

            <div class="cc-presence-choice">
              <label class="cc-radio-card" [class.selected]="confirmForm.get('present')?.value === true">
                <input type="radio" formControlName="present" [value]="true">
                <div class="cc-radio-content">
                  <div class="cc-radio-icon present"><i class="fas fa-user-check"></i></div>
                  <div class="cc-radio-text">
                    <strong>Oui, je serai présent(e)</strong>
                    <span>Je viens en personne retirer mon attestation de participation</span>
                  </div>
                  <div class="cc-radio-check"><i class="fas fa-check-circle"></i></div>
                </div>
              </label>

              <label class="cc-radio-card" [class.selected]="confirmForm.get('present')?.value === false">
                <input type="radio" formControlName="present" [value]="false">
                <div class="cc-radio-content">
                  <div class="cc-radio-icon absent"><i class="fas fa-user-times"></i></div>
                  <div class="cc-radio-text">
                    <strong>Non, je ne pourrai pas venir</strong>
                    <span>Je désigne un représentant ou reçois mon attestation à distance</span>
                  </div>
                  <div class="cc-radio-check"><i class="fas fa-check-circle"></i></div>
                </div>
              </label>
            </div>

            <!-- Représentant (si absent) -->
            <div class="cc-representant-block" *ngIf="confirmForm.get('present')?.value === false">
              <div class="cc-info-banner">
                <i class="fas fa-info-circle"></i>
                Si vous envoyez un représentant, indiquez ses coordonnées. Sinon, choisissez comment recevoir votre attestation.
              </div>

              <div class="cc-row">
                <div class="cc-field">
                  <label for="representant_nom">
                    <i class="fas fa-user-friends"></i>
                    Nom complet du représentant *
                  </label>
                  <input id="representant_nom" type="text" formControlName="representant_nom"
                         placeholder="Prénom et nom de votre représentant"
                         [class.invalid]="f['representant_nom'].touched && f['representant_nom'].invalid">
                  <div class="cc-error" *ngIf="f['representant_nom'].touched && f['representant_nom'].invalid">
                    Le nom du représentant est requis.
                  </div>
                </div>
                <div class="cc-field">
                  <label for="representant_tel">
                    <i class="fas fa-phone"></i>
                    Téléphone du représentant <span class="cc-optional">(optionnel)</span>
                  </label>
                  <input id="representant_tel" type="tel" formControlName="representant_tel"
                         placeholder="77 000 00 00">
                </div>
              </div>
            </div>

            <!-- Mode de réception de l'attestation -->
            <div class="cc-section-title">
              <i class="fas fa-scroll"></i> Comment souhaitez-vous recevoir votre attestation de participation ?
            </div>

            <div class="cc-mode-choice">
              <label class="cc-mode-card" [class.selected]="confirmForm.get('mode_reception')?.value === 'physique'"
                     [class.disabled]="confirmForm.get('present')?.value === false && !f['representant_nom'].value">
                <input type="radio" formControlName="mode_reception" value="physique"
                       [attr.disabled]="null">
                <div class="cc-mode-content">
                  <i class="fas fa-award"></i>
                  <strong>En main propre</strong>
                  <span>Remis lors de la cérémonie</span>
                </div>
              </label>

              <label class="cc-mode-card" [class.selected]="confirmForm.get('mode_reception')?.value === 'email'">
                <input type="radio" formControlName="mode_reception" value="email">
                <div class="cc-mode-content">
                  <i class="fas fa-envelope-open-text"></i>
                  <strong>Par email</strong>
                  <span>Attestation numérique envoyée par email</span>
                </div>
              </label>

              <label class="cc-mode-card" [class.selected]="confirmForm.get('mode_reception')?.value === 'whatsapp'">
                <input type="radio" formControlName="mode_reception" value="whatsapp">
                <div class="cc-mode-content">
                  <i class="fab fa-whatsapp"></i>
                  <strong>Par WhatsApp</strong>
                  <span>Attestation numérique via WhatsApp</span>
                </div>
              </label>
            </div>

            <!-- Commentaire libre -->
            <div class="cc-field cc-mt">
              <label for="commentaire">
                <i class="fas fa-comment-alt"></i> Message libre <span class="cc-optional">(optionnel)</span>
              </label>
              <textarea id="commentaire" formControlName="commentaire" rows="3"
                        placeholder="Un message pour l'équipe organisatrice..."></textarea>
            </div>

            <!-- Erreur soumission -->
            <div class="cc-error-box" *ngIf="submitError">
              <i class="fas fa-exclamation-circle"></i> {{ submitError }}
            </div>

            <!-- Doublon -->
            <div class="cc-warning-box" *ngIf="isDuplicate">
              <i class="fas fa-exclamation-triangle"></i>
              Vous avez déjà soumis une confirmation. Vous pouvez modifier votre réponse ci-dessous.
            </div>

            <button type="submit" class="cc-btn-primary cc-btn-submit" [disabled]="submitLoading">
              <span *ngIf="!submitLoading && !isDuplicate">
                <i class="fas fa-paper-plane"></i> Confirmer ma participation
              </span>
              <span *ngIf="!submitLoading && isDuplicate">
                <i class="fas fa-sync-alt"></i> Mettre à jour ma confirmation
              </span>
              <span *ngIf="submitLoading">
                <i class="fas fa-spinner fa-spin"></i> Envoi en cours…
              </span>
            </button>
          </form>
        </div>

        <!-- Étape 3 : succès -->
        <div class="cc-card cc-success-card" *ngIf="step === 'success'">
          <div class="cc-success-icon">
            <i class="fas fa-check-circle"></i>
          </div>
          <h2>Confirmation enregistrée !</h2>
          <p class="cc-success-msg">{{ successMessage }}</p>

          <div class="cc-recap" *ngIf="recapData">
            <div class="cc-recap-row">
              <i class="fas fa-user"></i>
              <span>{{ recapData.prenom }} {{ recapData.nom }}</span>
            </div>
            <div class="cc-recap-row">
              <i class="fas fa-calendar-alt"></i>
              <span>Dimanche 27 décembre 2026 à 09h00 — Maison de l'Île, Saint-Louis</span>
            </div>
            <div class="cc-recap-row">
              <i [class]="recapData.present ? 'fas fa-user-check' : 'fas fa-user-friends'"></i>
              <span *ngIf="recapData.present">Présent(e) en personne</span>
              <span *ngIf="!recapData.present">
                Représenté(e) par {{ recapData.representant_nom }}
              </span>
            </div>
            <div class="cc-recap-row">
              <i [class]="getModeIcon(recapData.mode_reception)"></i>
              <span>Attestation : {{ getModeLabel(recapData.mode_reception) }}</span>
            </div>
          </div>

          <button class="cc-btn-secondary" (click)="recommencer()">
            <i class="fas fa-redo"></i> Modifier ma confirmation
          </button>
        </div>

      </div>

      <!-- Footer -->
      <div class="cc-footer">
        <img src="assets/images/logo-penccum-ndongo.png" alt="Penccum Ndongo"
             onerror="this.style.display='none'" class="cc-footer-logo">
        <p>Concours de Poésie Inédit & Innovant · CP2i 2026</p>
        <p>
          Pour toute question :
          <a href="mailto:pencc.penccumndongo&#64;gmail.com" class="cc-footer-link">
            <i class="fas fa-envelope"></i> pencc.penccumndongo&#64;gmail.com
          </a>
        </p>
        <p>
          <a href="https://wa.me/221768415414" target="_blank" rel="noopener" class="cc-footer-whatsapp">
            <i class="fab fa-whatsapp"></i> Écrire sur WhatsApp
          </a>
        </p>
      </div>

    </div>
  `,
  styles: [`
    /* ── Page ─────────────────────────────────────────────── */
    .cc-page {
      min-height: 100vh;
      background: #f5f5f7;
      font-family: 'Segoe UI', system-ui, sans-serif;
    }

    /* ── Hero ─────────────────────────────────────────────── */
    .cc-hero {
      background: linear-gradient(135deg, #1a1a2e 0%, #16213e 60%, #0f3460 100%);
      color: white;
      padding: 48px 24px 40px;
      text-align: center;
    }
    .cc-hero-content { max-width: 640px; margin: 0 auto; }
    .cc-logo { height: 56px; margin-bottom: 20px; }
    .cc-badge {
      display: inline-flex; align-items: center; gap: 8px;
      background: rgba(254,122,18,.2); border: 1px solid rgba(254,122,18,.5);
      color: #fe7a12; padding: 6px 16px; border-radius: 20px;
      font-size: 13px; font-weight: 600; margin-bottom: 20px;
    }
    .cc-title {
      font-size: clamp(24px, 5vw, 36px); font-weight: 800;
      margin: 0 0 20px; color: #fff;
    }
    .cc-event-info {
      display: flex; justify-content: center; flex-wrap: wrap; gap: 20px;
      margin-bottom: 16px;
    }
    .cc-event-item {
      display: flex; align-items: center; gap: 8px;
      background: rgba(255,255,255,.1); padding: 8px 16px; border-radius: 20px;
      font-size: 14px;
    }
    .cc-event-item i { color: #fe7a12; }
    .cc-subtitle { color: #adb5bd; font-size: 15px; line-height: 1.6; margin: 0; }

    /* ── Container ─────────────────────────────────────────── */
    .cc-container {
      max-width: 680px; margin: 0 auto; padding: 32px 16px 48px;
    }

    /* ── Card ──────────────────────────────────────────────── */
    .cc-card {
      background: #fff; border-radius: 16px;
      box-shadow: 0 4px 24px rgba(0,0,0,.08);
      padding: 36px;
    }
    @media (max-width: 480px) { .cc-card { padding: 24px 16px; } }

    .cc-card-header { text-align: center; margin-bottom: 32px; }
    .cc-step-badge {
      display: inline-block; background: #fe7a12; color: white;
      font-size: 11px; font-weight: 700; padding: 4px 10px;
      border-radius: 20px; margin-bottom: 12px; letter-spacing: 1px;
    }
    .cc-card-header h2 {
      font-size: 22px; font-weight: 700; color: #1a1a2e; margin: 0 0 8px;
    }
    .cc-card-header p { color: #6c757d; font-size: 14px; margin: 0; }

    .cc-email-badge {
      display: inline-flex; align-items: center; gap: 8px;
      background: #e8f5e9; color: #2e7d32; padding: 8px 14px;
      border-radius: 8px; font-size: 14px; font-weight: 500;
    }
    .cc-email-badge i { color: #43a047; }
    .cc-change-email {
      background: none; border: none; cursor: pointer;
      color: #0081c1; font-size: 12px; padding: 0 0 0 8px;
      font-weight: 600; display: flex; align-items: center; gap: 4px;
    }

    /* ── Form ──────────────────────────────────────────────── */
    .cc-form { display: flex; flex-direction: column; gap: 20px; }
    .cc-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    @media (max-width: 540px) { .cc-row { grid-template-columns: 1fr; } }

    .cc-field { display: flex; flex-direction: column; gap: 6px; }
    .cc-field label {
      font-size: 13px; font-weight: 600; color: #343a40;
      display: flex; align-items: center; gap: 6px;
    }
    .cc-field label i { color: #fe7a12; width: 14px; }
    .cc-optional { font-weight: 400; color: #adb5bd; font-size: 12px; }

    input[type="text"], input[type="email"], input[type="tel"], textarea, select {
      border: 1.5px solid #dee2e6; border-radius: 8px;
      padding: 10px 14px; font-size: 14px; color: #212529;
      transition: border-color .2s, box-shadow .2s;
      outline: none; width: 100%; box-sizing: border-box;
    }
    input:focus, textarea:focus {
      border-color: #fe7a12;
      box-shadow: 0 0 0 3px rgba(254,122,18,.12);
    }
    input.invalid { border-color: #dc3545; }
    textarea { resize: vertical; min-height: 80px; }

    .cc-section-title {
      font-size: 14px; font-weight: 700; color: #1a1a2e;
      display: flex; align-items: center; gap: 8px;
      border-bottom: 2px solid #f0f0f0; padding-bottom: 8px; margin-top: 4px;
    }
    .cc-section-title i { color: #fe7a12; }
    .cc-mt { margin-top: 4px; }

    /* ── Présence radios ───────────────────────────────────── */
    .cc-presence-choice { display: flex; flex-direction: column; gap: 12px; }
    .cc-radio-card input { display: none; }
    .cc-radio-card {
      cursor: pointer; border: 2px solid #e9ecef; border-radius: 12px;
      padding: 16px; transition: all .2s; display: block;
    }
    .cc-radio-card:hover { border-color: #fe7a12; background: #fff8f0; }
    .cc-radio-card.selected { border-color: #fe7a12; background: #fff8f0; }
    .cc-radio-content {
      display: flex; align-items: center; gap: 14px; pointer-events: none;
    }
    .cc-radio-icon {
      width: 44px; height: 44px; border-radius: 10px;
      display: flex; align-items: center; justify-content: center;
      font-size: 18px; flex-shrink: 0;
    }
    .cc-radio-icon.present { background: #e8f5e9; color: #2e7d32; }
    .cc-radio-icon.absent  { background: #fff3e0; color: #e65100; }
    .cc-radio-text { flex: 1; }
    .cc-radio-text strong { display: block; font-size: 14px; color: #1a1a2e; }
    .cc-radio-text span   { font-size: 12px; color: #6c757d; }
    .cc-radio-check { color: #dee2e6; font-size: 20px; }
    .cc-radio-card.selected .cc-radio-check { color: #fe7a12; }

    /* ── Représentant ──────────────────────────────────────── */
    .cc-representant-block {
      background: #fff8f0; border: 1.5px dashed #fe7a12;
      border-radius: 12px; padding: 20px;
      display: flex; flex-direction: column; gap: 16px;
    }
    .cc-info-banner {
      display: flex; align-items: flex-start; gap: 10px;
      font-size: 13px; color: #6c757d;
    }
    .cc-info-banner i { color: #fe7a12; margin-top: 2px; flex-shrink: 0; }

    /* ── Mode réception ────────────────────────────────────── */
    .cc-mode-choice {
      display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px;
    }
    @media (max-width: 480px) { .cc-mode-choice { grid-template-columns: 1fr; } }

    .cc-mode-card input { display: none; }
    .cc-mode-card {
      cursor: pointer; border: 2px solid #e9ecef; border-radius: 10px;
      text-align: center; padding: 16px 8px; transition: all .2s; display: block;
    }
    .cc-mode-card:hover { border-color: #0081c1; }
    .cc-mode-card.selected { border-color: #0081c1; background: #e8f4fd; }
    .cc-mode-content { pointer-events: none; display: flex; flex-direction: column; gap: 4px; }
    .cc-mode-content i { font-size: 24px; color: #0081c1; margin-bottom: 4px; }
    .cc-mode-content strong { font-size: 13px; color: #1a1a2e; }
    .cc-mode-content span   { font-size: 11px; color: #6c757d; }

    /* ── Boutons ───────────────────────────────────────────── */
    .cc-btn-primary {
      width: 100%; padding: 14px; border: none; border-radius: 10px;
      background: linear-gradient(135deg, #fe7a12, #e06000);
      color: white; font-size: 15px; font-weight: 700;
      cursor: pointer; transition: all .2s; display: flex;
      align-items: center; justify-content: center; gap: 8px;
      box-shadow: 0 4px 12px rgba(254,122,18,.3);
    }
    .cc-btn-primary:hover:not(:disabled) {
      transform: translateY(-1px); box-shadow: 0 6px 16px rgba(254,122,18,.4);
    }
    .cc-btn-primary:disabled { opacity: .6; cursor: not-allowed; transform: none; }
    .cc-btn-submit { margin-top: 8px; }

    .cc-btn-secondary {
      display: inline-flex; align-items: center; gap: 8px;
      padding: 10px 20px; border: 2px solid #0081c1; border-radius: 8px;
      background: none; color: #0081c1; cursor: pointer; font-size: 14px;
      font-weight: 600; transition: all .2s; margin-top: 16px;
    }
    .cc-btn-secondary:hover { background: #0081c1; color: white; }

    /* ── Messages ──────────────────────────────────────────── */
    .cc-error { font-size: 12px; color: #dc3545; }
    .cc-error-box {
      background: #fff5f5; border: 1px solid #fcc; border-radius: 8px;
      padding: 12px 14px; color: #c0392b; font-size: 13px;
      display: flex; align-items: flex-start; gap: 8px;
    }
    .cc-warning-box {
      background: #fff8e1; border: 1px solid #ffe082; border-radius: 8px;
      padding: 12px 14px; color: #795548; font-size: 13px;
      display: flex; align-items: flex-start; gap: 8px;
    }

    /* ── Succès ────────────────────────────────────────────── */
    .cc-success-card { text-align: center; padding: 48px 36px; }
    .cc-success-icon {
      font-size: 64px; color: #43a047; margin-bottom: 20px; line-height: 1;
    }
    .cc-success-card h2 { font-size: 24px; color: #1a1a2e; margin: 0 0 12px; }
    .cc-success-msg { color: #6c757d; font-size: 15px; line-height: 1.6; margin-bottom: 24px; }

    .cc-recap {
      background: #f8f9fa; border-radius: 10px; padding: 20px;
      display: flex; flex-direction: column; gap: 12px;
      text-align: left; margin-bottom: 8px;
    }
    .cc-recap-row {
      display: flex; align-items: center; gap: 10px;
      font-size: 14px; color: #343a40;
    }
    .cc-recap-row i { color: #fe7a12; width: 16px; text-align: center; }

    /* ── Footer ────────────────────────────────────────────── */
    .cc-footer {
      text-align: center; padding: 24px 16px 32px;
      color: #adb5bd; font-size: 13px;
    }
    .cc-footer-logo { height: 32px; margin-bottom: 8px; opacity: .6; }
    .cc-footer p { margin: 4px 0; }
    .cc-footer strong { color: #6c757d; }
    .cc-footer-link {
      color: #0081c1; text-decoration: none; font-weight: 600;
      display: inline-flex; align-items: center; gap: 5px;
    }
    .cc-footer-link:hover { text-decoration: underline; }
    .cc-footer-whatsapp {
      display: inline-flex; align-items: center; gap: 6px;
      background: #25d366; color: white; padding: 6px 14px;
      border-radius: 20px; font-size: 13px; font-weight: 600;
      text-decoration: none; margin-top: 4px; transition: background .2s;
    }
    .cc-footer-whatsapp:hover { background: #1db954; }
  `]
})
export class ConfirmationCeremonieComponent implements OnInit {

  private apiUrl = environment.apiUrl + '/cp2i-confirmation-ceremonie.php';

  step: 'email' | 'form' | 'success' = 'email';

  emailForm!: FormGroup;
  confirmForm!: FormGroup;

  emailLoading  = false;
  emailError    = '';
  submitLoading = false;
  submitError   = '';
  successMessage = '';
  isDuplicate   = false;
  recapData: any = null;

  constructor(private fb: FormBuilder, private http: HttpClient) {}

  ngOnInit() {
    this.emailForm = this.fb.group({
      email: ['', [Validators.required, Validators.email]]
    });

    this.confirmForm = this.fb.group({
      prenom:           ['', Validators.required],
      nom:              ['', Validators.required],
      telephone:        ['', Validators.required],
      whatsapp:         [''],
      present:          [true, Validators.required],
      representant_nom: [''],
      representant_tel: [''],
      mode_reception:   ['physique', Validators.required],
      commentaire:      ['']
    });

    // Validation conditionnelle du représentant
    this.confirmForm.get('present')?.valueChanges.subscribe(present => {
      const repCtrl = this.confirmForm.get('representant_nom');
      if (!present) {
        repCtrl?.setValidators(Validators.required);
      } else {
        repCtrl?.clearValidators();
        repCtrl?.setValue('');
        this.confirmForm.get('representant_tel')?.setValue('');
      }
      repCtrl?.updateValueAndValidity();
    });
  }

  get f(): { [key: string]: AbstractControl } {
    return this.confirmForm.controls;
  }

  verifierEmail() {
    if (this.emailForm.invalid) { this.emailForm.markAllAsTouched(); return; }
    this.emailLoading = true;
    this.emailError   = '';

    const email = this.emailForm.get('email')!.value;

    this.http.get<any>(`${this.apiUrl}?action=check&email=${encodeURIComponent(email)}`)
      .subscribe({
        next: res => {
          this.emailLoading = false;

          // Email non reconnu — bloquer
          if (res.valid_participant === false) {
            this.emailError = res.message || "Cette adresse email ne correspond à aucun participant de la 4e édition du CP2i.";
            return;
          }

          // Pré-remplir les infos du participant depuis la base
          if (res.participant) {
            this.confirmForm.patchValue({
              nom:       res.participant.nom       || '',
              prenom:    res.participant.prenom    || '',
              telephone: res.participant.telephone || '',
              whatsapp:  res.participant.whatsapp  || ''
            });
          }

          // Déjà confirmé — pré-remplir la confirmation existante
          if (res.found && res.data) {
            const d = res.data;
            this.isDuplicate = true;
            this.confirmForm.patchValue({
              present:          !!d.present,
              representant_nom: d.representant_nom || '',
              representant_tel: d.representant_tel || '',
              mode_reception:   d.mode_reception   || 'physique',
              commentaire:      d.commentaire      || ''
            });
          }

          this.step = 'form';
        },
        error: () => {
          this.emailLoading = false;
          this.emailError   = "Impossible de vérifier votre email. Veuillez réessayer.";
        }
      });
  }

  soumettre() {
    if (this.confirmForm.invalid) { this.confirmForm.markAllAsTouched(); return; }

    this.submitLoading = true;
    this.submitError   = '';

    const payload = {
      ...this.confirmForm.value,
      email: this.emailForm.get('email')!.value
    };

    const url     = this.isDuplicate ? `${this.apiUrl}?action=modifier` : `${this.apiUrl}?action=confirmer`;
    const method$ = this.isDuplicate
      ? this.http.put<any>(url, payload)
      : this.http.post<any>(url, payload);

    method$.subscribe({
      next: res => {
        this.submitLoading = false;
        if (res.success) {
          this.successMessage = res.message;
          this.recapData = { ...payload };
          this.step = 'success';
        } else if (res.duplicate) {
          this.isDuplicate = true;
          this.submitError = res.message;
        } else {
          this.submitError = res.message;
        }
      },
      error: () => {
        this.submitLoading = false;
        this.submitError   = "Une erreur s'est produite. Veuillez réessayer.";
      }
    });
  }

  changerEmail() {
    this.step        = 'email';
    this.isDuplicate = false;
    this.submitError = '';
    this.emailError  = '';
    this.confirmForm.reset({ present: true, mode_reception: 'physique' });
  }

  recommencer() {
    this.step        = 'email';
    this.isDuplicate = false;
    this.submitError = '';
    this.emailError  = '';
    this.emailForm.reset();
    this.confirmForm.reset({ present: true, mode_reception: 'physique' });
  }

  getModeIcon(mode: string): string {
    const icons: Record<string, string> = {
      physique:  'fas fa-award',
      email:     'fas fa-envelope-open-text',
      whatsapp:  'fab fa-whatsapp'
    };
    return icons[mode] || 'fas fa-award';
  }

  getModeLabel(mode: string): string {
    const labels: Record<string, string> = {
      physique:  'Remise en main propre lors de la cérémonie',
      email:     'Attestation numérique envoyée par email',
      whatsapp:  'Attestation numérique envoyée par WhatsApp'
    };
    return labels[mode] || mode;
  }
}
