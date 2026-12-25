export type Role = 'admin' | 'piket' | 'wali_kelas' | 'guru' | 'kepala_madrasah';

export type AttendanceStatus =
  | 'hadir'
  | 'terlambat'
  | 'sakit'
  | 'izin'
  | 'dinas'
  | 'alpa';

export type AttendableType = 'teacher' | 'student';

export interface SchoolSettings {
  id?: number;
  name: string;
  npsn: string;
  address: string;
  logoUrl?: string | null;
  principalName: string;
  principalNip: string;
  timezone: 'Asia/Jakarta' | 'Asia/Makassar' | 'Asia/Jayapura' | string;
  operationalDays: number[];
  scanCooldownMinutes: number;
  piketLocationEnabled?: boolean;
  locationConfigured?: boolean;
  locationLatitude?: number | null;
  locationLongitude?: number | null;
  locationRadiusMeters?: number;
  recaptchaEnabled?: boolean;
  recaptchaSiteKey?: string | null;
}

export interface RecaptchaConfig {
  enabled: boolean;
  siteKey: string;
  secretKey: string;
}

export interface AcademicYear {
  id: number;
  name: string;
  semester: 'ganjil' | 'genap';
  startDate: string;
  endDate: string;
  isActive: boolean;
}

export interface User {
  id: number;
  name: string;
  username: string;
  role: Role;
  teacherId?: number | null;
  kioskPin?: string;
  hasKioskPin?: boolean;
  isActive: boolean;
  homeroomClassIds?: number[];
  isWakaKurikulum?: boolean;
}

export interface Classroom {
  id: number;
  academicYearId: number;
  name: string;
  level: string;
  homeroomTeacherId: number | null;
  homeroomTeacherName?: string | null;
  homeroomTeacherNip?: string | null;
}

export interface TeacherAccount {
  userId: number;
  username: string;
  role: 'guru' | 'wali_kelas';
  hasKioskPin: boolean;
  isActive: boolean;
}

export interface Teacher {
  id: number;
  nip: string;
  nuptk?: string;
  name: string;
  position: string;
  additionalTasks: string[];
  phone: string;
  qrToken: string;
  isActive: boolean;
  account?: TeacherAccount | null;
}

export interface Student {
  id: number;
  nisn: string;
  nis?: string;
  name: string;
  gender: 'L' | 'P';
  classId: number;
  parentPhone: string;
  qrToken: string;
  isActive: boolean;
}

export interface AttendanceRule {
  id: number;
  targetType: AttendableType;
  dayOfWeek: number | null;
  checkInTime: string;
  lateToleranceMinutes: number;
  checkInCutoffTime: string;
  checkOutStartTime: string;
}

export interface Holiday {
  id: number;
  date: string;
  endDate: string;
  name: string;
  description?: string;
  isNational: boolean;
}

export type CalendarEventCategory = 'semester' | 'mpls' | 'asesmen' | 'ujian' | 'rapor' | 'kegiatan';

export interface CalendarEvent {
  id: number;
  startDate: string;
  endDate: string;
  title: string;
  category: CalendarEventCategory;
  description?: string;
  source?: string;
  academicYear?: string;
}

export interface AttendanceRecord {
  id: number;
  date: string;
  attendableType: AttendableType;
  attendableId: number;
  checkIn: string | null;
  checkOut: string | null;
  lastScannedAt?: string | null;
  status: AttendanceStatus;
  notes: string;
  recordedBy?: number | null;
  updatedBy?: number | null;
}

export interface AttendanceLog {
  id: number;
  attendanceId: number;
  actorName: string;
  action: 'manual_create' | 'admin_correction' | 'alpa_override' | 'auto_alpa';
  oldStatus?: AttendanceStatus | null;
  newStatus?: AttendanceStatus;
  oldValues?: Record<string, unknown> | null;
  newValues?: Record<string, unknown> | null;
  reason: string;
  createdAt: string;
}

export interface ScanEvaluation {
  ok: boolean;
  httpStatus: number;
  code: string;
  tone: 'ok' | 'warn' | 'info' | 'err';
  headline: string;
  message: string;
  actionType?: 'check_in' | 'check_out';
  entityName?: string;
  entityRoleLabel?: string;
  entityType?: AttendableType;
  scanTime?: string;
  status?: AttendanceStatus;
  updatedRecord?: AttendanceRecord;
  auditLog?: Omit<AttendanceLog, 'id' | 'attendanceId'>;
}

export interface AppReleaseInfo {
  version: string;
  seenVersion?: string | null;
  releasedAt: string;
  title: string;
  summary: string;
  features: string[];
}

export interface SharedPageProps {
  auth: {
    user: User | null;
  };
  schoolSetting: SchoolSettings;
  activeAcademicYear: AcademicYear | null;
  appRelease?: AppReleaseInfo;
  flash: {
    success?: string | null;
    error?: string | null;
    warning?: string | null;
  };
  errors: Record<string, string>;
  [key: string]: unknown;
}
