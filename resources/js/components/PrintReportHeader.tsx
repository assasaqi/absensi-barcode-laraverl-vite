import { formatDisplayDateLong, getPrincipalTitle, getTodayIso } from '../services/date';
import { SchoolSettings } from '../types/attendance';

interface PrintReportHeaderProps {
  schoolSetting?: SchoolSettings | null;
  title: string;
  subtitle: string;
}

export function PrintReportHeader({ schoolSetting, title, subtitle }: PrintReportHeaderProps) {
  return (
    <div className="print-only-header" aria-hidden="true">
      <div className="print-kop">
        {schoolSetting?.logoUrl && (
          <img
            src={schoolSetting.logoUrl}
            alt={schoolSetting.name}
            className="print-kop-logo"
          />
        )}
        <div>
          <div className="print-kop-name">{schoolSetting?.name || 'Madrasah'}</div>
          <div className="print-kop-sub">
            {schoolSetting?.address || (schoolSetting?.npsn ? `NPSN: ${schoolSetting.npsn}` : '')}
            {schoolSetting?.address && schoolSetting?.npsn ? ` · NPSN: ${schoolSetting.npsn}` : ''}
          </div>
        </div>
      </div>
      <div className="print-meta">
        <div className="print-meta-title">{title}</div>
        <div className="print-meta-sub">{subtitle}</div>
      </div>
    </div>
  );
}

interface PrintReportFooterProps {
  schoolSetting?: SchoolSettings | null;
  signedDateIso?: string;
  homeroomSignatory?: {
    className: string;
    name: string;
    nip?: string | null;
  } | null;
}

export function PrintReportFooter({
  schoolSetting,
  signedDateIso,
  homeroomSignatory,
}: PrintReportFooterProps) {
  const dateLabel = formatDisplayDateLong(signedDateIso || getTodayIso());
  const principalTitle = getPrincipalTitle(schoolSetting?.name);

  return (
    <div className="print-only-footer" aria-hidden="true">
      <div className="print-signature-col">
        {homeroomSignatory && (
          <div className="print-signature-box">
            <div>&nbsp;</div>
            <div>Wali Kelas {homeroomSignatory.className},</div>
            <div className="print-signature-space" />
            <div className="print-signature-name">{homeroomSignatory.name}</div>
            {homeroomSignatory.nip && <div>PegID. {homeroomSignatory.nip}</div>}
          </div>
        )}
      </div>
      <div className="print-signature-col print-signature-right">
        <div className="print-signature-box">
          <div>{dateLabel}</div>
          <div>Mengetahui, {principalTitle}</div>
          <div className="print-signature-space" />
          <div className="print-signature-name">{schoolSetting?.principalName || '-'}</div>
          {schoolSetting?.principalNip && <div>PegID. {schoolSetting.principalNip}</div>}
        </div>
      </div>
    </div>
  );
}
