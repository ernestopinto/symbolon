import { HttpErrorResponse } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { Observable, catchError, finalize, map, switchMap, tap, throwError } from 'rxjs';
import {
  mapDtoToCaptureSession,
  mapDtoToInterpretation,
  mapDtoToIssuerDiscovery,
} from '../mappers/discovery.mapper';
import {
  mapCreateReciprocalInputToDto,
  mapDtoToJourney,
  mapDtoToJourneyMessage,
  mapDtoToMeetingInvitation,
  mapDtoToUnreadSummary,
  mapProposeMeetingInputToDto,
} from '../mappers/journey.mapper';
import {
  Interpretation,
  IssuerDiscovery,
  SubmitClaimInput,
  SubmitPlacementInput,
} from '../models/discovery.entity';
import {
  CreateReciprocalDiscoveryInput,
  Journey,
  JourneyMessage,
  MeetingInvitation,
  ProposeMeetingInput,
  UnreadSummary,
} from '../models/journey.entity';
import { DiscoveryApiService } from './discovery-api.service';
import { JourneyApiService } from './journey-api.service';
import { SeekerApiService } from './seeker-api.service';

@Injectable({ providedIn: 'root' })
export class JourneyFacadeService {
  private readonly _api = inject(JourneyApiService);
  private readonly _discoveryApi = inject(DiscoveryApiService);
  private readonly _seekerApi = inject(SeekerApiService);

  private readonly _journeys = signal<readonly Journey[]>([]);
  private readonly _messages = signal<readonly JourneyMessage[]>([]);
  private readonly _unreadSummary = signal<UnreadSummary>({
    UnreadMessagesCount: 0,
    LatestJourneyUuid: null,
    LatestSenderName: null,
    PendingMeetingsCount: 0,
    LatestMeetingJourneyUuid: null,
    LatestMeetingPlaceLabel: null,
    LatestMeetingProposerName: null,
  });
  private readonly _isLoading = signal<boolean>(false);
  private readonly _isSendingMessage = signal<boolean>(false);
  private readonly _errorMessage = signal<string | null>(null);

  public readonly journeys = this._journeys.asReadonly();
  public readonly messages = this._messages.asReadonly();
  public readonly unreadSummary = this._unreadSummary.asReadonly();
  public readonly isLoading = this._isLoading.asReadonly();
  public readonly isSendingMessage = this._isSendingMessage.asReadonly();
  public readonly errorMessage = this._errorMessage.asReadonly();

  public submitInterpretation(
    discoveryUuid: string,
    responseText: string
  ): Observable<Interpretation> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.submitInterpretation(discoveryUuid, responseText).pipe(
      map((res) => mapDtoToInterpretation(res.interpretation)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public decideDiscovery(
    discoveryUuid: string,
    decision: 'accept' | 'dismiss'
  ): Observable<{ readonly Discovery: IssuerDiscovery; readonly Journey: Journey | null }> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.decideDiscovery(discoveryUuid, decision).pipe(
      map((res) => ({
        Discovery: mapDtoToIssuerDiscovery(res.discovery),
        Journey: res.journey ? mapDtoToJourney(res.journey) : null,
      })),
      tap((result) => {
        if (result.Journey !== null) {
          this.upsertJourney(result.Journey);
        }
      }),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public loadJourneys(): Observable<readonly Journey[]> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.getJourneys().pipe(
      map((res) => res.journeys.map(mapDtoToJourney)),
      tap((items) => this._journeys.set(items)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public reloadJourney(journeyUuid: string): Observable<Journey> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.getJourney(journeyUuid).pipe(
      map((res) => mapDtoToJourney(res.journey)),
      tap((journey) => this.upsertJourney(journey)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public createReciprocalDraft(input: CreateReciprocalDiscoveryInput): Observable<Journey> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api
      .createReciprocalDiscovery(input.JourneyUuid, mapCreateReciprocalInputToDto(input))
      .pipe(
        map((res) => mapDtoToJourney(res.journey)),
        tap((journey) => this.upsertJourney(journey)),
        catchError((err: unknown) => this.handleError(err)),
        finalize(() => this._isLoading.set(false))
      );
  }

  public submitReciprocalPlacement(
    journeyUuid: string,
    input: SubmitPlacementInput
  ): Observable<Journey> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._discoveryApi.createCaptureSession(input.DiscoveryUuid).pipe(
      map((res) => mapDtoToCaptureSession(res.captureSession)),
      switchMap((session) => {
        const formData = new FormData();
        formData.append('capture_nonce', session.Nonce);
        formData.append('pinned_lat', String(input.PinnedLat));
        formData.append('pinned_lng', String(input.PinnedLng));
        formData.append('captured_lat', String(input.CapturedLat));
        formData.append('captured_lng', String(input.CapturedLng));
        formData.append('gps_accuracy_meters', String(input.GpsAccuracyMeters));
        formData.append('photo', input.Photo, input.Photo.name);

        return this._discoveryApi.submitPlacement(input.DiscoveryUuid, formData);
      }),
      switchMap(() => this._api.getJourney(journeyUuid)),
      map((res) => mapDtoToJourney(res.journey)),
      tap((journey) => this.upsertJourney(journey)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public submitReciprocalClaim(journeyUuid: string, input: SubmitClaimInput): Observable<Journey> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    const idempotencyKey = this.generateIdempotencyKey();

    return this._seekerApi.createSeekerCaptureSession(input.DiscoveryUuid).pipe(
      map((res) => mapDtoToCaptureSession(res.captureSession)),
      switchMap((session) => {
        const formData = new FormData();
        formData.append('idempotency_key', idempotencyKey);
        formData.append('capture_nonce', session.Nonce);
        formData.append('captured_lat', String(input.CapturedLat));
        formData.append('captured_lng', String(input.CapturedLng));
        formData.append('gps_accuracy_meters', String(input.GpsAccuracyMeters));
        formData.append('photo', input.Photo, input.Photo.name);

        return this._seekerApi.submitClaim(input.DiscoveryUuid, idempotencyKey, formData);
      }),
      switchMap(() => this._api.getJourney(journeyUuid)),
      map((res) => mapDtoToJourney(res.journey)),
      tap((journey) => this.upsertJourney(journey)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public consentChat(journeyUuid: string): Observable<Journey> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.consentChat(journeyUuid).pipe(
      map((res) => mapDtoToJourney(res.journey)),
      tap((journey) => this.upsertJourney(journey)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public loadMessages(journeyUuid: string): Observable<readonly JourneyMessage[]> {
    this._errorMessage.set(null);

    return this._api.getMessages(journeyUuid).pipe(
      map((res) => res.messages.map(mapDtoToJourneyMessage)),
      tap((items) => {
        this._messages.set(items);
        this.markLocalJourneyRead(journeyUuid);
      }),
      switchMap((items) =>
        this._api.getUnreadSummary().pipe(
          map(mapDtoToUnreadSummary),
          tap((summary) => this._unreadSummary.set(summary)),
          map(() => items),
          catchError(() => [items])
        )
      ),
      catchError((err: unknown) => this.handleError(err))
    );
  }

  public loadUnreadSummary(): Observable<UnreadSummary> {
    return this._api.getUnreadSummary().pipe(
      map(mapDtoToUnreadSummary),
      tap((summary) => this._unreadSummary.set(summary))
    );
  }

  public clearUnreadSummary(): void {
    this._unreadSummary.set({
      UnreadMessagesCount: 0,
      LatestJourneyUuid: null,
      LatestSenderName: null,
      PendingMeetingsCount: 0,
      LatestMeetingJourneyUuid: null,
      LatestMeetingPlaceLabel: null,
      LatestMeetingProposerName: null,
    });
  }

  public clearMessages(): void {
    this._messages.set([]);
  }

  public sendMessage(journeyUuid: string, body: string): Observable<JourneyMessage> {
    this._isSendingMessage.set(true);
    this._errorMessage.set(null);

    return this._api.sendMessage(journeyUuid, body).pipe(
      map((res) => mapDtoToJourneyMessage(res.message)),
      tap((msg) => this._messages.set([...this._messages(), msg])),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isSendingMessage.set(false))
    );
  }

  public proposeNextCycle(journeyUuid: string): Observable<Journey> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.proposeNextCycle(journeyUuid).pipe(
      map((res) => mapDtoToJourney(res.journey)),
      tap((journey) => this.upsertJourney(journey)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public acceptNextCycle(journeyUuid: string): Observable<Journey> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.acceptNextCycle(journeyUuid).pipe(
      map((res) => mapDtoToJourney(res.journey)),
      tap((journey) => this.upsertJourney(journey)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public proposeMeeting(input: ProposeMeetingInput): Observable<MeetingInvitation> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api
      .proposeMeeting(input.JourneyUuid, mapProposeMeetingInputToDto(input))
      .pipe(
        map((res) => mapDtoToMeetingInvitation(res.meeting)),
        switchMap((meeting) =>
          this._api.getJourney(input.JourneyUuid).pipe(
            map((res) => mapDtoToJourney(res.journey)),
            tap((journey) => this.upsertJourney(journey)),
            map(() => meeting)
          )
        ),
        catchError((err: unknown) => this.handleError(err)),
        finalize(() => this._isLoading.set(false))
      );
  }

  public respondMeeting(
    journeyUuid: string,
    meetingUuid: string,
    decision: 'accept' | 'decline' | 'cancel'
  ): Observable<MeetingInvitation> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.respondMeeting(journeyUuid, meetingUuid, decision).pipe(
      map((res) => mapDtoToMeetingInvitation(res.meeting)),
      switchMap((meeting) =>
        this._api.getJourney(journeyUuid).pipe(
          map((res) => mapDtoToJourney(res.journey)),
          tap((journey) => this.upsertJourney(journey)),
          switchMap(() =>
            this._api.getUnreadSummary().pipe(
              map(mapDtoToUnreadSummary),
              tap((summary) => this._unreadSummary.set(summary)),
              map(() => meeting),
              catchError(() => [meeting])
            )
          )
        )
      ),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public pauseJourney(journeyUuid: string): Observable<Journey> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.pauseJourney(journeyUuid).pipe(
      map((res) => mapDtoToJourney(res.journey)),
      tap((journey) => this.upsertJourney(journey)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public resumeJourney(journeyUuid: string): Observable<Journey> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.resumeJourney(journeyUuid).pipe(
      map((res) => mapDtoToJourney(res.journey)),
      tap((journey) => this.upsertJourney(journey)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public closeJourney(journeyUuid: string, reason?: string): Observable<Journey> {
    this._isLoading.set(true);
    this._errorMessage.set(null);

    return this._api.closeJourney(journeyUuid, reason).pipe(
      map((res) => mapDtoToJourney(res.journey)),
      tap((journey) => this.upsertJourney(journey)),
      catchError((err: unknown) => this.handleError(err)),
      finalize(() => this._isLoading.set(false))
    );
  }

  public clearError(): void {
    this._errorMessage.set(null);
  }

  private upsertJourney(updated: Journey): void {
    const existing = this._journeys();
    const replaced = existing.some((item) => item.Uuid === updated.Uuid)
      ? existing.map((item) => (item.Uuid === updated.Uuid ? updated : item))
      : [updated, ...existing];
    this._journeys.set(replaced);
  }

  private markLocalJourneyRead(journeyUuid: string): void {
    this._journeys.set(
      this._journeys().map((item) =>
        item.Uuid === journeyUuid
          ? { ...item, Chat: { ...item.Chat, UnreadCount: 0 } }
          : item
      )
    );
  }

  private generateIdempotencyKey(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
      return crypto.randomUUID();
    }

    const bytes = new Uint8Array(16);
    crypto.getRandomValues(bytes);
    return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
  }

  private handleError(err: unknown): Observable<never> {
    const message = this.extractSafeErrorMessage(err);
    this._errorMessage.set(message);

    return throwError(() => new Error(message));
  }

  private extractSafeErrorMessage(err: unknown): string {
    if (err instanceof HttpErrorResponse) {
      const payload = err.error as
        | { readonly message?: string; readonly errors?: Readonly<Record<string, readonly string[]>> }
        | null;

      if (payload?.errors) {
        const first = Object.values(payload.errors)[0];
        if (first && first.length > 0) {
          return first[0];
        }
      }

      if (typeof payload?.message === 'string' && payload.message.trim().length > 0) {
        return payload.message;
      }
    }

    return 'Unable to complete the request. Please try again.';
  }
}
