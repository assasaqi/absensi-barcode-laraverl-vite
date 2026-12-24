import { useCallback, useEffect, useState } from 'react';
import { postJson } from './http';

export interface GeoCoordinates {
  latitude: number;
  longitude: number;
  accuracy: number | null;
}

export type PicketLocationStatus =
  | 'idle'
  | 'checking'
  | 'ready'
  | 'out_of_range'
  | 'error'
  | 'not_configured';

export interface UsePicketLocationOptions {
  enabled: boolean;
  locationConfigured: boolean | undefined;
  radiusMeters: number | null | undefined;
}

export interface PicketLocationState {
  status: PicketLocationStatus;
  coords: GeoCoordinates | null;
  distanceMeters: number | null;
  errorMessage: string | null;
  refreshLocation: () => Promise<PicketLocationCheckResult | null>;
}

export interface PicketLocationCheckResult {
  status: PicketLocationStatus;
  coords: GeoCoordinates | null;
  distanceMeters: number | null;
  errorMessage: string | null;
}

interface ServerLocationVerifyResponse {
  ok: boolean;
  status: 'ready' | 'out_of_range' | 'not_configured';
  distanceMeters: number | null;
  radiusMeters: number;
  message: string | null;
}

export function formatGeolocationError(err: unknown): string {
  if (typeof err === 'object' && err !== null && 'code' in err) {
    const code = (err as { code?: number }).code;
    if (code === 1) {
      return 'Izin lokasi ditolak di browser. Aktifkan izin lokasi untuk situs ini lalu coba lagi.';
    }
    if (code === 2) {
      return 'Lokasi GPS perangkat tidak tersedia. Pastikan GPS/Layanan Lokasi aktif.';
    }
    if (code === 3) {
      return 'Permintaan lokasi GPS habis waktu. Coba perbarui lokasi lagi.';
    }
  }

  if (err instanceof Error && err.message) {
    return err.message;
  }

  return 'Gagal membaca lokasi perangkat.';
}

export function requestCurrentPosition(options?: PositionOptions): Promise<GeoCoordinates> {
  return new Promise((resolve, reject) => {
    if (typeof navigator === 'undefined' || !('geolocation' in navigator)) {
      reject(new Error('Browser ini tidak mendukung akses lokasi GPS.'));
      return;
    }

    if (
      typeof window !== 'undefined' &&
      !window.isSecureContext &&
      window.location.hostname !== 'localhost' &&
      window.location.hostname !== '127.0.0.1'
    ) {
      reject(new Error('Akses GPS memerlukan koneksi HTTPS yang aman.'));
      return;
    }

    navigator.geolocation.getCurrentPosition(
      (position) => {
        resolve({
          latitude: Number(position.coords.latitude.toFixed(7)),
          longitude: Number(position.coords.longitude.toFixed(7)),
          accuracy: Number.isFinite(position.coords.accuracy)
            ? Math.round(position.coords.accuracy)
            : null,
        });
      },
      (err) => {
        reject(new Error(formatGeolocationError(err)));
      },
      {
        enableHighAccuracy: true,
        timeout: 12000,
        maximumAge: 15000,
        ...options,
      },
    );
  });
}

export function usePicketLocation({
  enabled,
  locationConfigured,
}: UsePicketLocationOptions): PicketLocationState {
  const [status, setStatus] = useState<PicketLocationStatus>('idle');
  const [coords, setCoords] = useState<GeoCoordinates | null>(null);
  const [distanceMeters, setDistanceMeters] = useState<number | null>(null);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  const configured = Boolean(locationConfigured);

  const refreshLocation = useCallback(async (): Promise<PicketLocationCheckResult | null> => {
    if (!enabled) return null;
    if (!configured) {
      const msg =
        'Lokasi madrasah belum dikonfigurasi. Hubungi Super Admin untuk mengatur koordinat madrasah.';
      setStatus('not_configured');
      setCoords(null);
      setDistanceMeters(null);
      setErrorMessage(msg);
      return { status: 'not_configured', coords: null, distanceMeters: null, errorMessage: msg };
    }

    setStatus('checking');
    setErrorMessage(null);

    try {
      const nextCoords = await requestCurrentPosition();
      const verification = await postJson<ServerLocationVerifyResponse>('/api/location/verify', {
        latitude: nextCoords.latitude,
        longitude: nextCoords.longitude,
      });

      const nextStatus: PicketLocationStatus = verification.ok
        ? 'ready'
        : verification.status === 'not_configured'
          ? 'not_configured'
          : 'out_of_range';

      setCoords(nextCoords);
      setDistanceMeters(verification.distanceMeters);
      setStatus(nextStatus);
      setErrorMessage(verification.message);

      return {
        status: nextStatus,
        coords: nextCoords,
        distanceMeters: verification.distanceMeters,
        errorMessage: verification.message,
      };
    } catch (err) {
      const msg = formatGeolocationError(err);
      setStatus('error');
      setCoords(null);
      setDistanceMeters(null);
      setErrorMessage(msg);
      return { status: 'error', coords: null, distanceMeters: null, errorMessage: msg };
    }
  }, [enabled, configured]);

  useEffect(() => {
    if (!enabled) {
      setStatus('idle');
      setCoords(null);
      setDistanceMeters(null);
      setErrorMessage(null);
      return;
    }

    void refreshLocation();
  }, [enabled, refreshLocation]);

  if (!enabled) {
    return {
      status: 'idle',
      coords: null,
      distanceMeters: null,
      errorMessage: null,
      refreshLocation,
    };
  }

  return {
    status,
    coords,
    distanceMeters,
    errorMessage,
    refreshLocation,
  };
}
