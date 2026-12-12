import {
  AfterViewInit,
  Component,
  ElementRef,
  OnDestroy,
  effect,
  input,
  output,
  viewChild,
} from '@angular/core';
import * as L from 'leaflet';
import { GeoPoint, GeoPosition } from '../../core/models/geo.entity';

const DEFAULT_CENTER: readonly [number, number] = [41.1496, -8.611];
const DEFAULT_ZOOM = 13;
const PIN_RADIUS_METERS = 75;

@Component({
  selector: 'app-symbolon-map',
  standalone: true,
  templateUrl: './symbolon-map.component.html',
})
export class SymbolonMapComponent implements AfterViewInit, OnDestroy {
  public readonly pinnedPoint = input<GeoPoint | null>(null);
  public readonly userPosition = input<GeoPosition | null>(null);
  public readonly centerOn = input<GeoPoint | null>(null);
  public readonly interactivePin = input<boolean>(false);

  public readonly pinChanged = output<GeoPoint>();

  private readonly _mapHost = viewChild.required<ElementRef<HTMLDivElement>>('mapContainer');

  private _map: L.Map | null = null;
  private _pinLayer: L.LayerGroup | null = null;
  private _userLayer: L.LayerGroup | null = null;

  public constructor() {
    effect(() => {
      const pin = this.pinnedPoint();
      this.renderPin(pin);
    });

    effect(() => {
      const userPos = this.userPosition();
      this.renderUserPosition(userPos);
    });

    effect(() => {
      const target = this.centerOn();
      if (target !== null && this._map !== null) {
        this._map.setView([target.Latitude, target.Longitude], 16, { animate: true });
      }
    });
  }

  public ngAfterViewInit(): void {
    const hostEl = this._mapHost().nativeElement;
    const initial = this.centerOn() ?? this.pinnedPoint();

    this._map = L.map(hostEl, {
      center: initial ? [initial.Latitude, initial.Longitude] : [DEFAULT_CENTER[0], DEFAULT_CENTER[1]],
      zoom: initial ? 16 : DEFAULT_ZOOM,
      zoomControl: true,
    });

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      attribution: '&copy; OpenStreetMap contributors',
      maxZoom: 19,
    }).addTo(this._map);

    this._pinLayer = L.layerGroup().addTo(this._map);
    this._userLayer = L.layerGroup().addTo(this._map);

    this._map.on('click', (event: L.LeafletMouseEvent) => {
      if (!this.interactivePin()) {
        return;
      }

      this.pinChanged.emit({
        Latitude: Math.round(event.latlng.lat * 1_000_000) / 1_000_000,
        Longitude: Math.round(event.latlng.lng * 1_000_000) / 1_000_000,
      });
    });

    this.renderPin(this.pinnedPoint());
    this.renderUserPosition(this.userPosition());
  }

  public ngOnDestroy(): void {
    this._map?.remove();
    this._map = null;
  }

  private renderPin(pin: GeoPoint | null): void {
    if (this._pinLayer === null) {
      return;
    }

    this._pinLayer.clearLayers();

    if (pin === null) {
      return;
    }

    L.circle([pin.Latitude, pin.Longitude], {
      radius: PIN_RADIUS_METERS,
      color: '#2D4A3B',
      weight: 1.5,
      dashArray: '4 4',
      fillColor: '#2D4A3B',
      fillOpacity: 0.12,
    }).addTo(this._pinLayer);

    const pinMarker = L.circleMarker([pin.Latitude, pin.Longitude], {
      radius: 9,
      color: '#F4F0E7',
      weight: 3,
      fillColor: '#B67850',
      fillOpacity: 1,
    });

    // Safe DOM node tooltip — never interpolate dynamic strings into raw HTML (prevents XSS).
    const label = document.createElement('div');
    label.textContent = 'Pickup pin';
    pinMarker.bindTooltip(label, { direction: 'top', offset: [0, -10] });
    pinMarker.addTo(this._pinLayer);
  }

  private renderUserPosition(position: GeoPosition | null): void {
    if (this._userLayer === null) {
      return;
    }

    this._userLayer.clearLayers();

    if (position === null) {
      return;
    }

    L.circle([position.Latitude, position.Longitude], {
      radius: Math.min(position.AccuracyMeters, 150),
      color: '#2563EB',
      weight: 1,
      fillColor: '#3B82F6',
      fillOpacity: 0.14,
    }).addTo(this._userLayer);

    const dot = L.circleMarker([position.Latitude, position.Longitude], {
      radius: 6,
      color: '#FFFFFF',
      weight: 2,
      fillColor: '#2563EB',
      fillOpacity: 1,
    });

    const label = document.createElement('div');
    label.textContent = position.IsSimulated
      ? 'Dev GPS position (simulated)'
      : `Your GPS (±${Math.round(position.AccuracyMeters)}m)`;
    dot.bindTooltip(label, { direction: 'top', offset: [0, -8] });
    dot.addTo(this._userLayer);
  }
}
