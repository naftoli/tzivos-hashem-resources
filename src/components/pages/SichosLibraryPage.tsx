import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { SichosSearch } from '@/components/SichosSearch';
import { setCtxFrom } from '@/lib/navState';
import { featureFromPage, featuresOfSicha, laterFeatureIds, type SichaFeature } from '@/lib/sichaFeatures';
import { fetchRemotePageHtml } from '@/lib/siteApi';
import {
  bookByPage,
  bookLabel,
  generalByPage,
  SICHOS_CATALOG,
  sectionByPage,
  sichaById,
  specificByPage,
  type SichosBook,
  type SichosGeneral,
  type SichosItem,
  type SichosSection,
  type SichosSpecific,
} from '@/lib/sichos';
import { sichosPdfHref } from '@/lib/sichosPdf';

function Crumb({
  back,
  parts,
}: {
  back: string;
  parts: Array<{ id?: string; label: string }>;
}) {
  const navigate = useNavigate();
  return (
    <div className="crumb">
      <div className="wrap">
        <button className="back" type="button" onClick={() => navigate(`/${back}`)}>
          &#8592; Back
        </button>
        <span className="csep" />
        <button type="button" onClick={() => navigate('/home')}>
          Resources
        </button>
        <span className="sep">›</span>
        <button type="button" onClick={() => navigate('/campaign')}>
          Campaign
        </button>
        <span className="sep">›</span>
        <button type="button" onClick={() => navigate('/cHiskashrus')}>
          Hiskashrus
        </button>
        {parts.map((part) => (
          <span key={part.label}>
            <span className="sep">›</span>
            {part.id ? (
              <button type="button" onClick={() => navigate(`/${part.id}`)}>
                {part.label}
              </button>
            ) : (
              <span>{part.label}</span>
            )}
          </span>
        ))}
      </div>
    </div>
  );
}

function Bilingual({ yi, en }: { yi: string; en?: string }) {
  return (
    <>
      {yi ? (
        <b dir="rtl" lang="yi">
          {yi}
        </b>
      ) : null}
      {en ? <b>{en}</b> : null}
    </>
  );
}

function BilingualHead({ eyebrow, yi, en, note }: { eyebrow?: string; yi: string; en?: string; note?: string }) {
  return (
    <div className="sec-h sichos-head">
      {eyebrow ? <div className="eyebrow">{eyebrow}</div> : null}
      <h2>
        {yi ? (
          <span dir="rtl" lang="yi">
            {yi}
          </span>
        ) : null}
        {en ? <span>{en}</span> : null}
      </h2>
      {note ? <p>{note}</p> : null}
    </div>
  );
}

function CardGrid({
  items,
}: {
  items: Array<{ id: string; label?: string; yi: string; en?: string; extra?: string }>;
}) {
  const navigate = useNavigate();
  return (
    <div className="sichgrid">
      {items.map((item) => (
        <button key={item.id} type="button" className="sicha" onClick={() => navigate(`/${item.id}`)}>
          {item.label ? <span>{item.label}</span> : null}
          <Bilingual yi={item.yi} en={item.en} />
          {item.extra ? <span>{item.extra}</span> : null}
        </button>
      ))}
    </div>
  );
}

function BooksLevel() {
  return (
    <section className="page on" data-page="sichos">
      <Crumb back="cHiskashrus" parts={[{ label: 'Der Rebbe Ret Tzu Kinder' }]} />
      <div className="sec">
        <div className="wrap">
          <div className="sec-h sichos-head">
            <div className="eyebrow">Hiskashrus · Sichos</div>
            <h2>Der Rebbe Ret Tzu Kinder</h2>
            <p>The Rebbe Speaks to Children. Open a book, then a section, topic, and sicha.</p>
          </div>
          <SichosSearch>
            <CardGrid
              items={SICHOS_CATALOG.books.map((book) => ({
                id: book.id,
                label: `Book ${book.number}`,
                yi: book.topicYi,
                extra: `${book.sections.length} sections`,
              }))}
            />
          </SichosSearch>
        </div>
      </div>
    </section>
  );
}

function SectionsLevel({ book }: { book: SichosBook }) {
  return (
    <section className="page on" data-page={book.id}>
      <Crumb
        back="sichos"
        parts={[
          { id: 'sichos', label: 'Der Rebbe Ret Tzu Kinder' },
          { label: bookLabel(book) },
        ]}
      />
      <div className="sec">
        <div className="wrap">
          <BilingualHead eyebrow={`Book ${book.number}`} yi={book.topicYi} note="Book sections" />
          <CardGrid
            items={book.sections.map((section) => ({
              id: section.id,
              yi: section.yi,
              en: section.en,
            }))}
          />
        </div>
      </div>
    </section>
  );
}

function GeneralsLevel({ book, section }: { book: SichosBook; section: SichosSection }) {
  return (
    <section className="page on" data-page={section.id}>
      <Crumb
        back={book.id}
        parts={[
          { id: 'sichos', label: 'Der Rebbe Ret Tzu Kinder' },
          { id: book.id, label: bookLabel(book) },
          { label: section.en || section.yi },
        ]}
      />
      <div className="sec">
        <div className="wrap">
          <BilingualHead yi={section.yi} en={section.en} note="General topics" />
          <CardGrid
            items={section.generals.map((general) => ({
              id: general.id,
              yi: general.yi,
              en: general.en,
            }))}
          />
        </div>
      </div>
    </section>
  );
}

function SpecificsLevel({
  book,
  section,
  general,
}: {
  book: SichosBook;
  section: SichosSection;
  general: SichosGeneral;
}) {
  return (
    <section className="page on" data-page={general.id}>
      <Crumb
        back={section.id}
        parts={[
          { id: 'sichos', label: 'Der Rebbe Ret Tzu Kinder' },
          { id: book.id, label: bookLabel(book) },
          { id: section.id, label: section.en || section.yi },
          { label: general.en || general.yi },
        ]}
      />
      <div className="sec">
        <div className="wrap">
          <BilingualHead yi={general.yi} en={general.en} note="Specific topics" />
          <CardGrid
            items={general.specifics.map((specific) => ({
              id: specific.id,
              yi: specific.yi,
              en: specific.en,
            }))}
          />
        </div>
      </div>
    </section>
  );
}

function SpecificLevel({
  book,
  section,
  general,
  specific,
}: {
  book: SichosBook;
  section: SichosSection;
  general: SichosGeneral;
  specific: SichosSpecific;
}) {
  const items = specific.sichos
    .map((id) => sichaById(id))
    .filter((item): item is SichosItem => Boolean(item));
  if (items.length === 1) {
    return <SichaDetail item={items[0]} book={book} section={section} general={general} specific={specific} />;
  }
  return (
    <section className="page on" data-page={specific.id}>
      <Crumb
        back={general.id}
        parts={[
          { id: 'sichos', label: 'Der Rebbe Ret Tzu Kinder' },
          { id: book.id, label: bookLabel(book) },
          { id: section.id, label: section.en || section.yi },
          { id: general.id, label: general.en || general.yi },
          { label: specific.en || specific.yi },
        ]}
      />
      <div className="sec">
        <div className="wrap">
          <BilingualHead yi={specific.yi} en={specific.en} />
          <CardGrid
            items={items.map((item) => ({
              id: item.pageId,
              yi: item.ySpecific,
              en: item.eSpecific,
              extra: item.yVolume,
            }))}
          />
        </div>
      </div>
    </section>
  );
}

function SichaLanguageCard({
  rtl = false,
  heading,
  overview,
  href,
  title,
  source,
}: {
  rtl?: boolean;
  heading: string;
  overview: string;
  href: string;
  title: string;
  source: string;
}) {
  if (!overview && !href) return null;
  return (
    <div className="sicha-overview" {...(rtl ? { dir: 'rtl', lang: 'yi' } : {})}>
      {href ? (
        <a className="os-item" href={sichosPdfHref(href)} target="_blank" rel="noopener">
          <span className="os-ic">📖</span>
          <span>
            <b>{title}</b>
            <span dir="ltr">{source}</span>
          </span>
        </a>
      ) : null}
      {overview ? (
        <>
          <h3>{heading}</h3>
          <p>{overview}</p>
        </>
      ) : null}
    </div>
  );
}

/** Links to the feature pages that have this sicha. Nothing when there are none. */
function SichaFeatures({ sichaPageId }: { sichaPageId: string }) {
  const navigate = useNavigate();
  const [later, setLater] = useState<SichaFeature[]>([]);

  useEffect(() => {
    let alive = true;
    setLater([]);
    Promise.all(
      laterFeatureIds(sichaPageId).map(async (id) => {
        const html = await fetchRemotePageHtml(id);
        return html ? featureFromPage(id, new DOMParser().parseFromString(html, 'text/html')) : null;
      }),
    ).then((found) => {
      if (alive) setLater(found.filter((feature): feature is SichaFeature => feature !== null));
    });
    return () => {
      alive = false;
    };
  }, [sichaPageId]);

  const features = [...featuresOfSicha(sichaPageId), ...later];
  if (!features.length) return null;
  return (
    <div className="ordersub sicha-features">
      <div className="os-h">Where this sicha is featured</div>
      <div className="os-list">
        {features.map((feature) => (
          <button
            key={feature.id}
            type="button"
            className="os-item"
            onClick={() => {
              setCtxFrom('campaign');
              navigate(`/${feature.id}`);
            }}
          >
            <span className="os-ic">📄</span>
            <span>
              <b>{feature.title}</b>
              <span>{feature.context}</span>
            </span>
          </button>
        ))}
      </div>
    </div>
  );
}

function SichaDetail({
  item,
  book,
  section,
  general,
  specific,
}: {
  item: SichosItem;
  book: SichosBook;
  section: SichosSection;
  general: SichosGeneral;
  specific: SichosSpecific;
}) {
  // A topic with one sicha opens the sicha directly, so its own page is not a level to go back to.
  const onlySicha = specific.sichos.length === 1;
  const hasText = Boolean(item.yText.trim() || item.eText.trim());
  return (
    <section className="page on" data-page={item.pageId}>
      <Crumb
        back={onlySicha ? general.id : specific.id}
        parts={[
          { id: 'sichos', label: 'Der Rebbe Ret Tzu Kinder' },
          { id: book.id, label: bookLabel(book) },
          { id: section.id, label: section.en || section.yi },
          { id: general.id, label: general.en || general.yi },
          { id: onlySicha ? undefined : specific.id, label: specific.en || specific.yi },
          ...(onlySicha ? [] : [{ label: item.eVolume || item.yVolume }]),
        ]}
      />
      <div className="sec">
        <div className="wrap">
          <BilingualHead yi={item.ySpecific} en={item.eSpecific} />

          <SichaLanguageCard
            heading="Overview — English"
            overview={item.eOverview}
            href={item.eHref}
            title="The Rebbe Speaks to Children"
            source={item.eVolume}
          />
          <SichaLanguageCard
            rtl
            heading="Overview — Yiddish"
            overview={item.yOverview}
            href={item.yHref}
            title="דער רבי רעדט צו קינדער"
            source={`Der Rebbe Ret Tzu Kinder · ${item.yVolume}`}
          />

          <SichaFeatures sichaPageId={item.pageId} />

          {hasText ? (
            <div className="sicha-fulltext">
              <h3>Text of the Sicha</h3>
              {item.eText ? (
                <div>
                  <h4>English</h4>
                  <p>{item.eText}</p>
                </div>
              ) : null}
              {item.yText ? (
                <div dir="rtl" lang="yi">
                  <h4>Yiddish</h4>
                  <p>{item.yText}</p>
                </div>
              ) : null}
            </div>
          ) : null}
        </div>
      </div>
    </section>
  );
}

export function SichosLibraryPage({ pageId }: { pageId: string }) {
  const item = pageId.startsWith('sichos-y') || pageId.startsWith('sichos-e') ? sichaById(pageId) : undefined;
  if (item) {
    const book = SICHOS_CATALOG.books.find((b) => b.number === item.book);
    const section = book?.sections.find((s) => s.id === item.sectionId);
    const general = section?.generals.find((g) => g.id === item.generalId);
    const specific = general?.specifics.find((s) => s.id === item.specificId);
    if (book && section && general && specific) {
      return <SichaDetail item={item} book={book} section={section} general={general} specific={specific} />;
    }
  }

  const specificHit = specificByPage(pageId);
  if (specificHit) return <SpecificLevel {...specificHit} />;
  const generalHit = generalByPage(pageId);
  if (generalHit && pageId === generalHit.general.id) return <SpecificsLevel {...generalHit} />;
  const sectionHit = sectionByPage(pageId);
  if (sectionHit && pageId === sectionHit.section.id) return <GeneralsLevel {...sectionHit} />;
  const book = bookByPage(pageId);
  if (book && pageId === book.id) return <SectionsLevel book={book} />;
  if (pageId === 'sichos') return <BooksLevel />;

  return (
    <section className="page on" data-page={pageId}>
      <Crumb back="sichos" parts={[{ label: 'Sichos' }]} />
      <div className="sec">
        <div className="wrap">
          <div className="sec-h">
            <h2>Sicha not found</h2>
          </div>
        </div>
      </div>
    </section>
  );
}
