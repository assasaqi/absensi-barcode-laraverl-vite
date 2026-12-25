import { Head, usePage } from '@inertiajs/react';
import { DownloadSimple } from '@phosphor-icons/react';
import { SharedPageProps, Teacher } from '../types/attendance';

interface GuruCardPageProps extends SharedPageProps {
  teacher: Teacher;
}

const CARD_JPG_URL = '/kartu-qr-saya/jpg';

export default function GuruCardPage() {
  const { props } = usePage<GuruCardPageProps>();
  const { teacher } = props;

  return (
    <>
      <Head title="Kartu QR Saya" />

      <div className="report-page guru-card-page">
        <div className="page-header">
          <div>
            <h1 className="page-title">Kartu QR Saya</h1>
          </div>
          <div className="page-actions">
            <a
              href={`${CARD_JPG_URL}?download=1`}
              className="btn btn-primary"
              download
              aria-label="Unduh kartu QR format JPG"
              title="Unduh kartu QR format JPG"
            >
              <DownloadSimple size={18} aria-hidden="true" />
              <span>Unduh JPG</span>
            </a>
          </div>
        </div>

        <section className="panel-table" aria-label="Kartu QR Saya">
          <div className="panel-table-card-body guru-card-preview">
            <div className="guru-card-preview-frame">
              <img
                src={CARD_JPG_URL}
                alt={`Kartu QR ${teacher.name}`}
                className="guru-card-preview-image"
                width={1011}
                height={638}
              />
            </div>
          </div>
        </section>
      </div>
    </>
  );
}
