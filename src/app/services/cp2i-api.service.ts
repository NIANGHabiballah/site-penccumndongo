import { Injectable } from '@angular/core';
import { HttpClient, HttpHeaders } from '@angular/common/http';
import { Observable, BehaviorSubject, throwError } from 'rxjs';
import { retry, catchError } from 'rxjs/operators';
import { environment } from '../../environments/environment';

export interface User {
  id: number;
  email: string;
  nom: string;
  prenom: string;
  role: string;
  telephone?: string;
  whatsapp?: string;
  ville?: string;
}

export interface AuthResponse {
  success: boolean;
  token: string;
  user: User;
}

export interface Texte {
  id?: number;
  titre: string;
  contenu: string;
  langue: string;
  theme: string;
  nb_vers?: number;
  statut?: string;
  note?: number;
  commentaire?: string;
  created_at?: string;
}

@Injectable({
  providedIn: 'root'
})
export class Cp2iApiService {
  private baseUrl = environment.apiUrl;
  private currentUserSubject = new BehaviorSubject<User | null>(null);
  public currentUser$ = this.currentUserSubject.asObservable();

  constructor(private http: HttpClient) {
    this.loadStoredUser();
    this.setupActivityListener();
  }

  private getHeaders(): HttpHeaders {
    const token = localStorage.getItem('cp2i_token');
    return new HttpHeaders({
      'Content-Type': 'application/json',
      'Authorization': token ? `Bearer ${token}` : ''
    });
  }

  private loadStoredUser(): void {
    const user = localStorage.getItem('cp2i_user');
    const token = localStorage.getItem('cp2i_token');
    
    if (user && token && this.isAuthenticated()) {
      this.currentUserSubject.next(JSON.parse(user));
    } else if (token || user) {
      // Nettoyer seulement s'il y a des données à nettoyer
      localStorage.removeItem('cp2i_token');
      localStorage.removeItem('cp2i_user');
      this.currentUserSubject.next(null);
    }
  }

  register(userData: any): Observable<AuthResponse> {
    console.log('Registering user with URL:', `${this.baseUrl}/cp2i-auth.php?action=register`);
    console.log('User data:', userData);
    return this.http.post<AuthResponse>(`${this.baseUrl}/cp2i-auth.php?action=register`, userData);
  }

  login(credentials: any): Observable<AuthResponse> {
    return this.http.post<AuthResponse>(`${this.baseUrl}/cp2i-auth.php?action=login`, credentials);
  }

  setAuthData(token: string, user: User): void {
    localStorage.setItem('cp2i_token', token);
    localStorage.setItem('cp2i_user', JSON.stringify(user));
    this.currentUserSubject.next(user);
  }

  setCurrentUser(user: User): void {
    localStorage.setItem('cp2i_user', JSON.stringify(user));
    this.currentUserSubject.next(user);
  }

  logout(): void {
    localStorage.removeItem('cp2i_token');
    localStorage.removeItem('cp2i_user');
    this.currentUserSubject.next(null);
  }

  isAuthenticated(): boolean {
    const token = localStorage.getItem('cp2i_token');
    if (!token) return false;
    
    try {
      const payload = JSON.parse(atob(token.split('.')[1]));
      const now = Math.floor(Date.now() / 1000);
      
      // Token valide
      
      if (payload.exp < now) {
        console.log('Token expired, logging out');
        this.logout();
        return false;
      }
      
      return true;
    } catch (error) {
      console.log('Token validation error:', error);
      this.logout();
      return false;
    }
  }

  getCurrentUser(): User | null {
    return this.currentUserSubject.value;
  }

  submitText(texte: Texte, editionId?: number): Observable<any> {
    const data = editionId ? { ...texte, edition_id: editionId } : texte;
    return this.http.post(`${this.baseUrl}/cp2i-textes.php`, data, { headers: this.getHeaders() });
  }
  
  updateText(texte: Texte): Observable<any> {
    return this.http.put(`${this.baseUrl}/cp2i-textes.php`, texte, { headers: this.getHeaders() });
  }

  getUserTexts(editionId?: number): Observable<any> {
    const params = editionId ? `?edition_id=${editionId}` : '';
    return this.http.get(`${this.baseUrl}/cp2i-textes.php${params}`, { headers: this.getHeaders() });
  }

  getEditions(): Observable<any> {
    return this.http.get(`${this.baseUrl}/cp2i-editions.php`, { headers: this.getHeaders() });
  }

  getActiveEdition(): Observable<any> {
    return this.http.get(`${this.baseUrl}/cp2i-editions.php?action=active`, { headers: this.getHeaders() });
  }

  updateEditionDates(editionNumero: number, schedule: any): Observable<any> {
    return this.http.put(`${this.baseUrl}/cp2i-editions.php`, { numero: editionNumero, ...schedule }, { headers: this.getHeaders() });
  }

  // Méthode améliorée pour récupérer les textes avec validation
  getUserTextsValidated(): Observable<any> {
    return this.getUserTexts();
  }

  fixDashboardData(): Observable<any> {
    return this.getUserTexts();
  }

  getAllTexts(editionId?: number): Observable<any> {
    const params = editionId ? `?edition_id=${editionId}` : '';
    return this.http.get(`${this.baseUrl}/cp2i-textes.php${params}`, { headers: this.getHeaders() });
  }

  updateTextStatus(id: number, statut: string, note?: number, commentaire?: string): Observable<any> {
    return this.http.put(`${this.baseUrl}/cp2i-textes.php`, 
      { id, statut, note, commentaire }, 
      { headers: this.getHeaders() }
    );
  }

  getDashboardStats(editionId?: number): Observable<any> {
    const params = editionId ? `?edition_id=${editionId}` : '';
    return this.http.get(`${this.baseUrl}/cp2i-admin-stats.php${params}`, { headers: this.getHeaders() });
  }

  getProfile(): Observable<any> {
    return this.http.get(`${this.baseUrl}/cp2i-dashboard.php?action=profile`, { headers: this.getHeaders() });
  }

  updateProfile(data: { nom: string; prenom: string; telephone: string; whatsapp: string; ville: string }): Observable<any> {
    return this.http.put(`${this.baseUrl}/cp2i-dashboard.php?action=update_profile`, data, { headers: this.getHeaders() });
  }

  // Méthodes admin
  getUsers(editionId?: number): Observable<any> {
    const params = editionId ? `?action=get_users&edition_id=${editionId}` : '?action=get_users';
    return this.http.get(`${this.baseUrl}/cp2i-dashboard.php${params}`, { headers: this.getHeaders() });
  }

  assignCorrector(texteId: number, correctorId: number): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-dashboard.php?action=assign_corrector`, 
      { texte_id: texteId, corrector_id: correctorId }, 
      { headers: this.getHeaders() }
    ).pipe(
      retry(2),
      catchError(error => {
        console.error('Erreur assignCorrector:', error);
        return throwError(error);
      })
    );
  }

  bulkAssignCorrecteurs(texteId: number, correctorIds: number[]): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-dashboard.php?action=bulk_assign`,
      { texte_id: texteId, corrector_ids: correctorIds },
      { headers: this.getHeaders() }
    );
  }

  unassignCorrector(texteId: number, correctorId: number): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-dashboard.php?action=unassign_corrector`, 
      { texte_id: texteId, corrector_id: correctorId }, 
      { headers: this.getHeaders() }
    ).pipe(
      retry(2),
      catchError(error => {
        console.error('Erreur unassignCorrector:', error);
        return throwError(error);
      })
    );
  }

  removeAllAssignments(): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-dashboard.php?action=remove_all_assignments`, 
      {}, 
      { headers: this.getHeaders() }
    ).pipe(
      retry(2),
      catchError(error => {
        console.error('Erreur removeAllAssignments:', error);
        return throwError(error);
      })
    );
  }

  getAllAccounts(): Observable<any> {
    return this.http.get(`${this.baseUrl}/cp2i-accounts.php`, { headers: this.getHeaders() });
  }

  changePassword(currentPassword: string, newPassword: string): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-password.php`, {
      current_password: currentPassword,
      new_password: newPassword
    }, { headers: this.getHeaders() });
  }

  getHistory(editionId?: number): Observable<any> {
    const params = editionId ? `?edition_id=${editionId}` : '';
    return this.http.get(`${this.baseUrl}/cp2i-history.php${params}`, { headers: this.getHeaders() });
  }

  requestPasswordReset(email: string): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-reset-password.php?action=request`, { email });
  }

  resetPassword(token: string, email: string, password: string): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-reset-password.php?action=reset`, {
      token, email, password
    });
  }

  updateUser(userId: number, userData: any): Observable<any> {
    return this.http.put(`${this.baseUrl}/cp2i-accounts.php`, 
      { id: userId, ...userData }, 
      { headers: this.getHeaders() }
    );
  }

  deleteUser(userId: number): Observable<any> {
    return this.http.delete(`${this.baseUrl}/cp2i-accounts.php?id=${userId}`, 
      { headers: this.getHeaders() }
    );
  }

  // Méthodes d'évaluation
  getEvaluations(editionId?: number): Observable<any> {
    const params = editionId ? `?action=list&edition_id=${editionId}` : '?action=list';
    return this.http.get(`${this.baseUrl}/cp2i-evaluations.php${params}`, { headers: this.getHeaders() });
  }

  saveEvaluation(evaluationData: any): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-evaluations.php?action=evaluate`, 
      evaluationData, 
      { headers: this.getHeaders() }
    );
  }

  getEvaluationHistory(texteId: number): Observable<any> {
    return this.http.get(`${this.baseUrl}/cp2i-evaluations.php?action=history&texte_id=${texteId}`, 
      { headers: this.getHeaders() }
    );
  }

  reassignTexte(participantId: number, correctorId: number): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-evaluations.php?action=reassign`, 
      { participant_id: participantId, corrector_id: correctorId }, 
      { headers: this.getHeaders() }
    );
  }

  sendEvaluationReminders(): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-evaluations.php?action=send_reminders`, 
      {}, 
      { headers: this.getHeaders() }
    );
  }

  // Méthodes de messagerie
  getMessages(editionId?: number): Observable<any> {
    const params = editionId ? `?edition_id=${editionId}` : '';
    return this.http.get(`${this.baseUrl}/cp2i-messages.php${params}`, { headers: this.getHeaders() });
  }

  getRecipients(editionId?: number): Observable<any> {
    const params = editionId ? `?action=recipients&edition_id=${editionId}` : '?action=recipients';
    return this.http.get(`${this.baseUrl}/cp2i-dashboard.php${params}`, { headers: this.getHeaders() });
  }

  sendMessage(messageData: any): Observable<any> {
    console.log('Sending to:', `${this.baseUrl}/cp2i-messages.php`);
    return this.http.post(`${this.baseUrl}/cp2i-messages.php`, 
      messageData, 
      { headers: this.getHeaders() }
    );
  }

  deleteMessage(messageId: number): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-dashboard.php?action=delete_message`, 
      { message_id: messageId }, 
      { headers: this.getHeaders() }
    );
  }

  refreshTokenIfNeeded(): void {
    const token = localStorage.getItem('cp2i_token');
    if (!token) return;

    try {
      const payload = JSON.parse(atob(token.split('.')[1]));
      const now = Math.floor(Date.now() / 1000);
      const timeUntilExpiry = payload.exp - now;
      
      // Renouveler si le token expire dans moins de 30 minutes
      if (timeUntilExpiry < 1800 && timeUntilExpiry > 0) {
        this.refreshToken().subscribe({
          next: (response: any) => {
            if (response.token) {
              localStorage.setItem('cp2i_token', response.token);
            }
          },
          error: () => this.logout()
        });
      }
    } catch (error) {
      this.logout();
    }
  }

  private refreshToken(): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-auth.php?action=refresh`, {}, { headers: this.getHeaders() });
  }

  private setupActivityListener(): void {
    const events = ['mousedown', 'mousemove', 'keypress', 'scroll', 'touchstart', 'click'];
    
    events.forEach(event => {
      document.addEventListener(event, () => {
        if (this.isAuthenticated()) {
          this.refreshTokenIfNeeded();
        }
      }, { passive: true });
    });
  }

  // Méthodes pour le correcteur
  getCorrecteurTexts(editionId?: number): Observable<any> {
    const params = editionId ? `?action=textes&edition_id=${editionId}` : '?action=textes';
    return this.http.get(`${this.baseUrl}/cp2i-correcteur.php${params}`, { headers: this.getHeaders() });
  }

  getCorrecteurMessages(editionId?: number): Observable<any> {
    const params = editionId ? `?action=messages&edition_id=${editionId}` : '?action=messages';
    return this.http.get(`${this.baseUrl}/cp2i-correcteur.php${params}`, { headers: this.getHeaders() });
  }

  getCorrecteurHistory(editionId?: number): Observable<any> {
    const params = editionId ? `?action=history&edition_id=${editionId}` : '?action=history';
    return this.http.get(`${this.baseUrl}/cp2i-correcteur.php${params}`, { headers: this.getHeaders() });
  }

  getCorrecteurStats(editionId?: number): Observable<any> {
    const params = editionId ? `?action=stats&edition_id=${editionId}` : '?action=stats';
    return this.http.get(`${this.baseUrl}/cp2i-correcteur.php${params}`, { headers: this.getHeaders() });
  }

  markMessageAsRead(messageId: number): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-correcteur.php?action=mark_read`, 
      { message_id: messageId }, 
      { headers: this.getHeaders() }
    );
  }

  // Méthodes pour le participant
  getParticipantMessages(editionId?: number): Observable<any> {
    const params = editionId ? `?action=messages&edition_id=${editionId}` : '?action=messages';
    return this.http.get(`${this.baseUrl}/cp2i-participant.php${params}`, { headers: this.getHeaders() });
  }

  getParticipantHistory(): Observable<any> {
    return this.http.get(`${this.baseUrl}/cp2i-participant.php?action=history`, { headers: this.getHeaders() });
  }

  getDetailedEvaluations(): Observable<any> {
    return this.http.get(`${this.baseUrl}/get-evaluations-fixed-positioning.php`, { headers: this.getHeaders() });
  }

  // Méthode de fallback pour l'ancienne API
  getDetailedEvaluationsLegacy(): Observable<any> {
    return this.http.get(`${this.baseUrl}/evaluations-mouhamadou.php`);
  }

  getTextCorrections(texteId: number): Observable<any> {
    return this.http.get(`${this.baseUrl}/get-evaluation-details.php?texte_id=${texteId}`, { headers: this.getHeaders() });
  }

  getParticipantEvaluations(): Observable<any> {
    return this.http.get(`${this.baseUrl}/cp2i-dashboard.php?action=evaluations`, { headers: this.getHeaders() });
  }

  // Validation des données
  validateUserData(): Observable<any> {
    return this.http.get(`${this.baseUrl}/cp2i-data-validation.php?action=validate`, { headers: this.getHeaders() });
  }

  cleanInconsistentData(): Observable<any> {
    return this.http.get(`${this.baseUrl}/cp2i-data-validation.php?action=clean&admin=true`, { headers: this.getHeaders() });
  }

  // Méthode pour récupérer le classement réel
  getClassement(editionId?: number, langue?: string, theme?: string): Observable<any> {
    const p = new URLSearchParams();
    if (editionId) p.set('edition_id', String(editionId));
    if (langue)    p.set('langue', langue);
    if (theme)     p.set('theme', theme);
    const qs = p.toString() ? '?' + p.toString() : '';
    return this.http.get(`${this.baseUrl}/cp2i-classement.php${qs}`, { headers: this.getHeaders() });
  }

  deleteTexte(texteId: number): Observable<any> {
    return this.http.delete(`${this.baseUrl}/cp2i-textes.php?id=${texteId}`, { headers: this.getHeaders() });
  }

  // Récupérer toutes les évaluations pour un texte spécifique depuis cp2i_evaluations
  getEvaluationsForTexte(texteId: number): Observable<any> {
    return this.http.get(`${this.baseUrl}/get-evaluations-by-texte.php?texte_id=${texteId}`, { headers: this.getHeaders() });
  }

  getAllEvaluationsByEdition(editionId: number): Observable<any> {
    return this.http.get(`${this.baseUrl}/get-all-evaluations.php?edition_id=${editionId}`, { headers: this.getHeaders() });
  }

  // Récupérer les notes et classement pour l'admin avec détails par critère
  getAdminNotesClassement(): Observable<any> {
    return this.http.get(`${this.baseUrl}/get-admin-notes-classement.php`, { headers: this.getHeaders() });
  }

  // Forcer le recalcul des notes moyennes
  forceRecalculateNotes(): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-dashboard.php?action=recalculate_notes`, {}, { headers: this.getHeaders() });
  }

  // Vérifier la cohérence des données de notes
  checkNotesConsistency(): Observable<any> {
    return this.http.get(`${this.baseUrl}/cp2i-dashboard.php?action=check_notes_consistency`, { headers: this.getHeaders() });
  }

  // Réparer les données de notes incohérentes
  repairNotesData(): Observable<any> {
    return this.http.post(`${this.baseUrl}/cp2i-dashboard.php?action=repair_notes_data`, {}, { headers: this.getHeaders() });
  }

  // Manuscrit
  getManuscritPreview(): Observable<any> {
    return this.http.get(`${this.baseUrl}/cp2i-manuscrit.php?action=preview`, { headers: this.getHeaders() });
  }

  getManuscritUrl(): string {
    return `${this.baseUrl}/cp2i-manuscrit.php?action=generate`;
  }

  getAuthToken(): string {
    return localStorage.getItem('cp2i_token') || '';
  }
}