import { useNavigate } from 'react-router-dom';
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

function Bilingual({ yi, en }: { yi: string; en: string }) {
  return (
    <>
      {yi ? (
        <b dir="rtl" lang="yi">
          {yi}
        </b>
      ) : null}
      {en ? <span>{en}</span> : null}
    </>
  );
}

function CardGrid({
  items,
}: {
  items: Array<{ id: string; label?: string; yi: string; en: string; extra?: string }>;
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
          <div className="sec-h">
            <div className="eyebrow">Hiskashrus · Sichos</div>
            <h2>Der Rebbe Ret Tzu Kinder</h2>
            <p>The Rebbe Speaks to Children. Open a book, then a section, topic, and sicha.</p>
          </div>
          <CardGrid
            items={SICHOS_CATALOG.books.map((book) => ({
              id: book.id,
              label: `Book ${book.number}`,
              yi: book.topicYi,
              en: `${book.sections.length} sections`,
            }))}
          />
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
          <div className="sec-h">
            <div className="eyebrow">Book {book.number}</div>
            <h2 dir="rtl" lang="yi">
              {book.topicYi}
            </h2>
            <p>Book sections</p>
          </div>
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
          <div className="sec-h">
            <div className="eyebrow" dir="rtl" lang="yi">
              {section.yi}
            </div>
            <h2>{section.en || section.yi}</h2>
            <p>General topics</p>
          </div>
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
          <div className="sec-h">
            <div className="eyebrow" dir="rtl" lang="yi">
              {general.yi}
            </div>
            <h2>{general.en || general.yi}</h2>
            <p>Specific topics</p>
          </div>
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
          <div className="sec-h">
            <div className="eyebrow" dir="rtl" lang="yi">
              {specific.yi}
            </div>
            <h2>{specific.en || specific.yi}</h2>
          </div>
          <CardGrid
            items={items.map((item) => ({
              id: item.pageId,
              yi: item.ySpecific || item.yid,
              en: item.eSpecific || item.eid,
              extra: item.yVolume,
            }))}
          />
        </div>
      </div>
    </section>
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
  const hasText = Boolean(item.yText.trim() || item.eText.trim());
  return (
    <section className="page on" data-page={item.pageId}>
      <Crumb
        back={specific.id}
        parts={[
          { id: 'sichos', label: 'Der Rebbe Ret Tzu Kinder' },
          { id: book.id, label: bookLabel(book) },
          { id: section.id, label: section.en || section.yi },
          { id: general.id, label: general.en || general.yi },
          { id: specific.id, label: specific.en || specific.yi },
          { label: item.eid || item.yid },
        ]}
      />
      <div className="sec">
        <div className="wrap">
          <div className="sec-h">
            <div className="eyebrow">
              {item.yid} · {item.eid}
            </div>
            {item.ySpecific ? (
              <h2 dir="rtl" lang="yi">
                {item.ySpecific}
              </h2>
            ) : (
              <h2>{item.eSpecific || item.yid}</h2>
            )}
            {item.ySpecific && item.eSpecific ? <p className="sicha-en-title">{item.eSpecific}</p> : null}
          </div>

          <div className="ordersub">
            <div className="os-h">PDF</div>
            <div className="os-list">
              {item.yHref ? (
                <a className="os-item" href={sichosPdfHref(item.yHref)} target="_blank" rel="noopener">
                  <span className="os-ic">📖</span>
                  <span>
                    <b>
                      <span dir="rtl" lang="yi">
                        דער רבי רעדט צו קינדער
                      </span>
                    </b>
                    <span>Der Rebbe Ret Tzu Kinder · {item.yVolume}</span>
                  </span>
                </a>
              ) : null}
              {item.eHref ? (
                <a className="os-item" href={sichosPdfHref(item.eHref)} target="_blank" rel="noopener">
                  <span className="os-ic">📖</span>
                  <span>
                    <b>The Rebbe Speaks to Children</b>
                    <span>{item.eVolume}</span>
                  </span>
                </a>
              ) : null}
            </div>
          </div>

          {item.eOverview ? (
            <div className="sicha-overview">
              <h3>Overview — English</h3>
              <p>{item.eOverview}</p>
            </div>
          ) : null}
          {item.yOverview ? (
            <div className="sicha-overview" dir="rtl" lang="yi">
              <h3>Overview — Yiddish</h3>
              <p>{item.yOverview}</p>
            </div>
          ) : null}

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
