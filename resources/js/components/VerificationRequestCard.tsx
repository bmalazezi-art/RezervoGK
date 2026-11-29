import { useRef, useState, type FormEvent } from "react";
import { router, useForm } from "@inertiajs/react";
import { t, useLocale } from "../i18n";
import { Button, Icon } from "./marketplace";
import { FieldError } from "./KeeperAuthShell";
import { preparePhoto } from "../lib/photoResize";

// Phone photos are about 4000px and several MB, above the 4000px rule and the server's 2MB upload limit.
// Shrink them on the device first; 2000px keeps the name, the face and the ID photo easy to read.
const DOCUMENT_MAX_SIDE = 2000;

export type VerificationRequestStatus = {
  status: "pending" | "approved" | "rejected" | "cancelled";
  submittedAt: string;
  reviewedAt: string | null;
  reviewNote: string | null;
};

type Field = "identity_document" | "selfie_document";

/** A drawn example: the keeper's face with the ID card held next to it, both fully in the picture. */
function SelfieExample() {
  return <svg className="verification-example" viewBox="0 0 160 120" role="img" aria-label={t("Shembull: fytyra jote dhe letërnjoftimi pranë saj, të dyja të qarta")}>
    <rect width="160" height="120" rx="12" fill="#eef3f1" />
    <circle cx="62" cy="46" r="20" fill="#c9d6d1" />
    <path d="M30 112c2-24 16-36 32-36s30 12 32 36" fill="#c9d6d1" />
    <circle cx="55" cy="44" r="2.2" fill="#071a18" /><circle cx="69" cy="44" r="2.2" fill="#071a18" />
    <path d="M55 54c4 3 10 3 14 0" stroke="#071a18" strokeWidth="2" fill="none" strokeLinecap="round" />
    <g transform="rotate(-6 118 66)">
      <rect x="92" y="48" width="52" height="34" rx="4" fill="#fff" stroke="#071a18" strokeWidth="2" />
      <rect x="97" y="54" width="14" height="18" rx="2" fill="#c9d6d1" />
      <rect x="115" y="56" width="24" height="3" rx="1.5" fill="#071a18" />
      <rect x="115" y="62" width="18" height="3" rx="1.5" fill="#8a9a95" />
      <rect x="115" y="68" width="22" height="3" rx="1.5" fill="#8a9a95" />
    </g>
    <path d="M96 84c-4 8-6 16-6 28" stroke="#c9d6d1" strokeWidth="9" strokeLinecap="round" />
    <circle cx="140" cy="18" r="10" fill="#baff29" /><path d="M135 18l3.5 3.5 6.5-7" stroke="#071a18" strokeWidth="2.4" fill="none" strokeLinecap="round" strokeLinejoin="round" />
  </svg>;
}

export default function VerificationRequestCard({ keeperId, verified, request }: {
  keeperId: number; verified: boolean; request: VerificationRequestStatus | null;
}) {
  useLocale();
  const inputs = { identity_document: useRef<HTMLInputElement>(null), selfie_document: useRef<HTMLInputElement>(null) };
  const [preparing, setPreparing] = useState<Field | null>(null);
  const form = useForm<{ identity_document: File | null; selfie_document: File | null; consent: boolean }>({ identity_document: null, selfie_document: null, consent: false });
  const choose = async (field: Field, chosen: File | null) => {
    form.clearErrors(field);
    if (!chosen) { form.setData(field, null); return; }
    setPreparing(field);
    form.setData(field, await preparePhoto(chosen, DOCUMENT_MAX_SIDE));
    setPreparing(null);
  };
  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    form.post(`/keepers/${keeperId}/verification-request`, {
      forceFormData: true, preserveScroll: true,
      onSuccess: () => { form.reset(); Object.values(inputs).forEach(input => { if (input.current) input.current.value = ""; }); },
    });
  };
  const cancel = () => {
    if (window.confirm(t("A dëshiron ta anulosh kërkesën? Të dyja fotografitë do të fshihen."))) {
      router.delete(`/keepers/${keeperId}/verification-request`, { preserveScroll: true });
    }
  };
  const upload = (field: Field, label: string, hint: string) => <div className="verification-upload-field">
    <label htmlFor={`${field}-${keeperId}`}>{label}</label>
    <small>{hint}</small>
    <input ref={inputs[field]} id={`${field}-${keeperId}`} type="file" accept="image/jpeg,image/png" required onChange={event => choose(field, event.target.files?.[0] ?? null)} />
    {preparing === field && <small>{t("Duke përgatitur fotografinë...")}</small>}
    <FieldError message={form.errors[field]} />
  </div>;

  return <article className={`panel verification-request-card${verified ? " is-verified" : ""}`}>
    <div className="panel-head"><div><h2>{t("Verifikimi i profilit")}</h2><span>{verified ? t("I verifikuar") : request?.status === "pending" ? t("Në shqyrtim") : t("Opsionale")}</span></div></div>
    {verified ? <p>{t("Emri dhe fotografia u kontrolluan nga Gjej portier. Badge-i nuk garanton aftësitë ose përvojën e portierit.")}</p>
      : request?.status === "pending" ? <><p>{t("Kërkesa jote është në shqyrtim. Fotografitë i sheh vetëm administratori.")}</p><button className="text-link" type="button" onClick={cancel}>{t("Anulo kërkesën")}</button></>
        : <><p>{t("Dërgo dy fotografi që administratori të konfirmojë se profili është i yti: letërnjoftimin dhe një selfie ku e mban letërnjoftimin pranë fytyrës.")}</p>{request?.status === "rejected" && <p className="verification-review-note">{t("Kërkesa e fundit nuk u pranua.")} {request.reviewNote}</p>}
          <div className="verification-example-box">
            <SelfieExample />
            <ul>
              <li>{t("Mbaje letërnjoftimin pranë fytyrës, me fotografinë nga kamera.")}</li>
              <li>{t("Fytyra dhe letërnjoftimi të duken të plota dhe të qarta.")}</li>
              <li>{t("Dritë e mirë, pa blic, pa syze dielli ose kapelë.")}</li>
              <li>{t("Emri dhe fotografia në letërnjoftim duhet të lexohen.")}</li>
            </ul>
          </div>
          <p className="verification-private-note"><Icon name="shield" size={16} /> {t("Fotografitë ruhen të enkriptuara dhe i sheh vetëm administratori. Nuk shfaqen në profil. Ruhen si dëshmi e verifikimit derisa ta fshish llogarinë. Mund ta mbulosh numrin personal dhe adresën.")}</p>
          <form className="verification-upload-form" onSubmit={submit}>
            {upload("identity_document", t("1. Fotografia e letërnjoftimit"), t("Pjesa e përparme, ku duken emri dhe fotografia."))}
            {upload("selfie_document", t("2. Selfie me letërnjoftimin"), t("Ti duke e mbajtur letërnjoftimin pranë fytyrës, si në shembull."))}
            <small>{t("JPG ose PNG. Fotot e mëdha zvogëlohen automatikisht.")}</small>
            <label className="verification-consent"><input type="checkbox" checked={form.data.consent} onChange={event => form.setData("consent", event.target.checked)} /><span>{t("Pajtohem që Gjej portier t'i ruajë këto fotografi të enkriptuara si dëshmi të verifikimit të identitetit tim, derisa ta fshij llogarinë.")}</span></label>
            <FieldError message={form.errors.consent} />
            <Button type="submit" disabled={form.processing || preparing !== null || !form.data.identity_document || !form.data.selfie_document || !form.data.consent}>{form.processing ? t("Duke dërguar...") : t("Dërgo për verifikim")}</Button>
          </form>
        </>}
  </article>;
}
