import { Injectable } from '@angular/core';
import { CanActivate, Router } from '@angular/router';
import { Cp2iApiService } from '../services/cp2i-api.service';

@Injectable({ providedIn: 'root' })
export class AdminGuard implements CanActivate {

  constructor(private cp2iApi: Cp2iApiService, private router: Router) {}

  canActivate(): boolean {
    if (!this.cp2iApi.isAuthenticated()) {
      this.router.navigate(['/cp2i']);
      return false;
    }
    const user = this.cp2iApi.getCurrentUser();
    if (user?.role !== 'admin') {
      this.router.navigate(['/cp2i']);
      return false;
    }
    return true;
  }
}
