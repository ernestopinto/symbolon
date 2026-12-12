import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import {
  DtoCreateReciprocalDiscoveryRequest,
  DtoCreateReciprocalResponse,
  DtoDiscoveryDecisionResponse,
  DtoJourneyMessagesResponse,
  DtoJourneysResponse,
  DtoProposeMeetingRequest,
  DtoSingleJourneyMessageResponse,
  DtoSingleJourneyResponse,
  DtoSingleMeetingResponse,
  DtoSubmitInterpretationResponse,
  DtoUnreadSummary,
} from '../models/journey.dto';

@Injectable({ providedIn: 'root' })
export class JourneyApiService {
  private readonly _http = inject(HttpClient);
  private readonly _baseUrl = environment.apiBaseUrl;

  public submitInterpretation(
    discoveryUuid: string,
    responseText: string
  ): Observable<DtoSubmitInterpretationResponse> {
    return this._http.post<DtoSubmitInterpretationResponse>(
      `${this._baseUrl}/discoveries/${encodeURIComponent(discoveryUuid)}/interpretation`,
      { response_text: responseText }
    );
  }

  public decideDiscovery(
    discoveryUuid: string,
    decision: 'accept' | 'dismiss'
  ): Observable<DtoDiscoveryDecisionResponse> {
    return this._http.post<DtoDiscoveryDecisionResponse>(
      `${this._baseUrl}/discoveries/${encodeURIComponent(discoveryUuid)}/decision`,
      { decision }
    );
  }

  public getJourneys(): Observable<DtoJourneysResponse> {
    return this._http.get<DtoJourneysResponse>(`${this._baseUrl}/journeys`);
  }

  public getUnreadSummary(): Observable<DtoUnreadSummary> {
    return this._http.get<DtoUnreadSummary>(`${this._baseUrl}/journeys/unread-summary`);
  }

  public getJourney(journeyUuid: string): Observable<DtoSingleJourneyResponse> {
    return this._http.get<DtoSingleJourneyResponse>(
      `${this._baseUrl}/journeys/${encodeURIComponent(journeyUuid)}`
    );
  }

  public createReciprocalDiscovery(
    journeyUuid: string,
    payload: DtoCreateReciprocalDiscoveryRequest
  ): Observable<DtoCreateReciprocalResponse> {
    return this._http.post<DtoCreateReciprocalResponse>(
      `${this._baseUrl}/journeys/${encodeURIComponent(journeyUuid)}/reciprocal-discoveries`,
      payload
    );
  }

  public consentChat(journeyUuid: string): Observable<DtoSingleJourneyResponse> {
    return this._http.post<DtoSingleJourneyResponse>(
      `${this._baseUrl}/journeys/${encodeURIComponent(journeyUuid)}/chat/consent`,
      {}
    );
  }

  public getMessages(journeyUuid: string): Observable<DtoJourneyMessagesResponse> {
    return this._http.get<DtoJourneyMessagesResponse>(
      `${this._baseUrl}/journeys/${encodeURIComponent(journeyUuid)}/messages`
    );
  }

  public sendMessage(
    journeyUuid: string,
    body: string
  ): Observable<DtoSingleJourneyMessageResponse> {
    return this._http.post<DtoSingleJourneyMessageResponse>(
      `${this._baseUrl}/journeys/${encodeURIComponent(journeyUuid)}/messages`,
      { body }
    );
  }

  public proposeNextCycle(journeyUuid: string): Observable<DtoSingleJourneyResponse> {
    return this._http.post<DtoSingleJourneyResponse>(
      `${this._baseUrl}/journeys/${encodeURIComponent(journeyUuid)}/next-cycle/propose`,
      {}
    );
  }

  public acceptNextCycle(journeyUuid: string): Observable<DtoSingleJourneyResponse> {
    return this._http.post<DtoSingleJourneyResponse>(
      `${this._baseUrl}/journeys/${encodeURIComponent(journeyUuid)}/next-cycle/accept`,
      {}
    );
  }

  public proposeMeeting(
    journeyUuid: string,
    payload: DtoProposeMeetingRequest
  ): Observable<DtoSingleMeetingResponse> {
    return this._http.post<DtoSingleMeetingResponse>(
      `${this._baseUrl}/journeys/${encodeURIComponent(journeyUuid)}/meetings`,
      payload
    );
  }

  public respondMeeting(
    journeyUuid: string,
    meetingUuid: string,
    decision: 'accept' | 'decline' | 'cancel'
  ): Observable<DtoSingleMeetingResponse> {
    return this._http.post<DtoSingleMeetingResponse>(
      `${this._baseUrl}/journeys/${encodeURIComponent(journeyUuid)}/meetings/${encodeURIComponent(meetingUuid)}/respond`,
      { decision }
    );
  }

  public pauseJourney(journeyUuid: string): Observable<DtoSingleJourneyResponse> {
    return this._http.post<DtoSingleJourneyResponse>(
      `${this._baseUrl}/journeys/${encodeURIComponent(journeyUuid)}/pause`,
      {}
    );
  }

  public resumeJourney(journeyUuid: string): Observable<DtoSingleJourneyResponse> {
    return this._http.post<DtoSingleJourneyResponse>(
      `${this._baseUrl}/journeys/${encodeURIComponent(journeyUuid)}/resume`,
      {}
    );
  }

  public closeJourney(
    journeyUuid: string,
    reason?: string
  ): Observable<DtoSingleJourneyResponse> {
    return this._http.post<DtoSingleJourneyResponse>(
      `${this._baseUrl}/journeys/${encodeURIComponent(journeyUuid)}/close`,
      reason ? { reason } : {}
    );
  }
}
