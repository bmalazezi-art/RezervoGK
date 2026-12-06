import { useForm } from "@inertiajs/react";
import { useState, type FormEvent } from "react";
import { t, useLocale } from "../i18n";
import { FieldError } from "./KeeperAuthShell";

type Role = "goalkeeper" | "organizer";

/** "Your country is not here yet?": lets visitors from other countries tell us where to open next. */
export function CountryInterest() {
  useLocale();
  const [open, setOpen] = useState(false);
  const [sent, setSent] = useState(false);
  const form = useForm({ country: "", city: "", role: "organizer" as Role, contact: "", consent: false, website: "" });
  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    form.post("/country-interest", { preserveScroll: true, preserveState: true, onSuccess: () => { form.reset(); setSent(true); } });
  };

  return <section className="section country-interest" aria-labelledby="country-interest-heading">
    <div className="country-interest-intro">
      <span className="country-interest-globe" aria-hidden="true">🌍</span>
      <div>
        <h2 id="country-interest-heading">{t("Shteti yt nuk është këtu ende?")}</h2>
        <p>{t("Tani jemi në Kosovë, Shqipëri, Maqedoninë e Veriut, Mal të Zi, Gjermani, Austri, Francë, Holandë, SHBA, Kanada dhe Australi. Na trego ku je dhe e hapim qytetin tënd kur të ketë mjaft portierë dhe organizatorë.")}</p>
      </div>
      {!open && !sent && <button type="button" className="btn btn-dark" onClick={() => setOpen(true)}>{t("Kërko shtetin tënd")}</button>}
    </div>

    {sent && <p className="country-interest-thanks" role="status">✅ {t("Faleminderit! E shënuam. Sa më shumë njerëz nga qyteti yt, aq më shpejt e hapim.")}</p>}

    {open && !sent && <form className="country-interest-form" onSubmit={submit} noValidate>
      <label>{t("Shteti")}<input value={form.data.country} onChange={event => form.setData("country", event.target.value)} maxLength={60} placeholder={t("p.sh. Zvicër")} autoComplete="country-name" required /><FieldError message={form.errors.country} /></label>
      <label>{t("Qyteti")}<input value={form.data.city} onChange={event => form.setData("city", event.target.value)} maxLength={80} placeholder={t("p.sh. Zürich")} autoComplete="address-level2" required /><FieldError message={form.errors.city} /></label>
      <fieldset className="country-interest-role"><legend>{t("Je")}</legend>
        {([["organizer", "⚽ Organizator, kërkoj portier"], ["goalkeeper", "🧤 Portier"]] as [Role, string][]).map(([value, label]) =>
          <label key={value} className={form.data.role === value ? "selected" : ""}><input type="radio" name="role" value={value} checked={form.data.role === value} onChange={() => form.setData("role", value)} /> {t(label)}</label>)}
        <FieldError message={form.errors.role} />
      </fieldset>
      <label className="country-interest-contact">{t("Email ose WhatsApp")}<input value={form.data.contact} onChange={event => form.setData("contact", event.target.value)} maxLength={120} placeholder={t("Që të të njoftojmë kur të hapet")} autoComplete="email" required /><FieldError message={form.errors.contact} /></label>
      {<label className="country-interest-consent"><input type="checkbox" checked={form.data.consent} onChange={event => form.setData("consent", event.target.checked)} /> <span>{t("Pranoj që Gjej portier ta ruajë këtë kontakt vetëm për të më njoftuar kur hapet qyteti im. Mund të kërkoj fshirjen në çdo kohë.")}</span><FieldError message={form.errors.consent} /></label>}
      <input className="country-interest-trap" tabIndex={-1} autoComplete="off" aria-hidden="true" value={form.data.website} onChange={event => form.setData("website", event.target.value)} />
      <div className="country-interest-actions">
        <button type="button" className="btn btn-outline" onClick={() => { setOpen(false); form.clearErrors(); }}>{t("Mbyll")}</button>
        <button type="submit" className="btn btn-dark" disabled={form.processing}>{t("Dërgo")}</button>
      </div>
    </form>}
  </section>;
}
