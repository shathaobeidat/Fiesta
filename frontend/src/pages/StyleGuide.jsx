import { useState } from 'react'
import { useI18n } from '../i18n/I18nContext.jsx'
import { HeartIcon, SearchIcon } from '../components/Icons.jsx'
import { Button, IconButton } from '../components/ds/Button.jsx'
import { Field } from '../components/ds/Field.jsx'
import { Dropdown, MenuItem, MenuSeparator } from '../components/ds/Dropdown.jsx'
import { Badge, Price, Rating, Skeleton, StateBlock } from '../components/ds/Display.jsx'
import { ProviderCard, ServiceTile } from '../components/ds/Cards.jsx'
import { Modal } from '../components/ds/Modal.jsx'
import { Logo } from '../components/ds/Logo.jsx'
import { useToast } from '../components/ds/Toast.jsx'

/*
 * Living style guide of the Fiesta design system (development only: the route
 * exists only when Vite runs in dev mode). Every colour, type style and component
 * with its states, on one page, for review.
 */
const COLORS = [
  ['Warm Beige', '--fx-beige', '#F5EBDD'],
  ['Blush Pink', '--fx-blush', '#EFC6CE'],
  ['Soft Lavender', '--fx-lavender', '#D9C5E8'],
  ['Butter Yellow', '--fx-butter', '#F6DFA6'],
  ['Sage Green', '--fx-sage', '#C9D9C5'],
  ['Ivory White', '--fx-ivory', '#FFFDF9'],
  ['Ink (text)', '--fx-ink', '#3B2A22'],
  ['Blush ink (text/lines)', '--fx-primary-ink', '#A45A6B'],
]

const SAMPLE_SERVICE = {
  id: 999001,
  name: 'Custom Celebration Cake',
  name_ar: 'كيكة احتفال حسب الطلب',
  price: '18.000',
  pricing_method: 'per_item',
  image: 'https://images.unsplash.com/photo-1558301211-0d8c8ddee6ec',
  rating: 4.8,
  reviews_count: 24,
  category: { slug: 'sweets', name: 'Sweets', name_ar: 'حلويات' },
  provider: { id: 1, name: 'Sukkar Bakery', name_ar: 'مخبز سكر' },
}

const SAMPLE_PROVIDER = { id: 999002, name: 'Bloom Atelier', name_ar: 'بلوم أتيليه', city: 'Amman', rating: 4.6, reviews_count: 18 }

function Section({ title, children }) {
  return (
    <section style={{ display: 'grid', gap: 'var(--fx-s4)', padding: 'var(--fx-s6) 0', borderTop: '1px solid var(--fx-line)' }}>
      <h2 className="fx-title fx-title--sm">{title}</h2>
      {children}
    </section>
  )
}

const row = { display: 'flex', flexWrap: 'wrap', gap: 'var(--fx-s3)', alignItems: 'center' }

export default function StyleGuide() {
  const { pick } = useI18n()
  const toast = useToast()
  const [modal, setModal] = useState(null)

  return (
    <div className="fx-container" style={{ padding: 'var(--fx-s7) 0', fontFamily: 'var(--fx-font-body)', color: 'var(--fx-ink)' }}>
      <p className="fx-eyebrow">Fiesta design system</p>
      <h1 className="fx-title fx-title--lg">Style guide</h1>
      <p className="fx-lead">Development only. Existing pages do not use these styles until their own redesign.</p>

      <Section title="Logo">
        <div style={{ ...row, gap: 'var(--fx-s6)' }}>
          <Logo variant="full" to={null} />
          <Logo variant="header" to={null} />
        </div>
      </Section>

      <Section title="Colours">
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(150px, 1fr))', gap: 'var(--fx-s3)' }}>
          {COLORS.map(([name, token, hex]) => (
            <div key={token} className="fx-card">
              <div style={{ height: 72, background: `var(${token})`, borderBottom: '1px solid var(--fx-line)' }} />
              <div style={{ padding: 'var(--fx-s3)', fontSize: 'var(--fx-text-sm)' }}>
                <strong>{name}</strong><br /><span className="fx-muted">{hex}</span>
              </div>
            </div>
          ))}
        </div>
      </Section>

      <Section title="Typography">
        <p className="fx-eyebrow">Eyebrow · curated packages</p>
        <h2 className="fx-title fx-title--lg">Every detail, in one place</h2>
        <h3 className="fx-title fx-title--md">Thoughtfully paired, honestly priced</h3>
        <h4 className="fx-title fx-title--sm">Section title</h4>
        <p className="fx-lead">Lead paragraph: tell us the occasion, the guests and your budget.</p>
        <p className="fx-text">Body text with a <a className="fx-link" href="#top">text link</a>.</p>
      </Section>

      <Section title="Buttons">
        <div style={row}>
          <Button>Primary</Button>
          <Button variant="secondary">Secondary</Button>
          <Button variant="ghost">Ghost</Button>
          <Button variant="quiet">Quiet</Button>
          <Button loading>Saving</Button>
          <Button disabled>Disabled</Button>
          <Button size="sm">Small</Button>
          <Button size="lg">Large</Button>
        </div>
        <div style={row}>
          <IconButton label="Favorites" count={3}><HeartIcon /></IconButton>
          <IconButton label="Search"><SearchIcon /></IconButton>
        </div>
      </Section>

      <Section title="Form fields">
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: 'var(--fx-s4)' }}>
          <Field label="Guests" type="number" placeholder="30" hint="Between 15 and 60 guests." />
          <Field label="Email" type="email" defaultValue="lina@" error="Please enter a valid email address." />
          <Field label="Occasion" as="select" defaultValue="birthday">
            <option value="birthday">Birthday</option>
            <option value="graduation">Graduation</option>
            <option value="baby-shower">Baby Shower</option>
          </Field>
          <Field label="Notes" as="textarea" placeholder="Pastel pink theme…" />
          <Field label="Disabled" disabled defaultValue="Not editable" />
        </div>
      </Section>

      <Section title="Badges, price, rating">
        <div style={row}>
          <Badge>Default</Badge>
          <Badge tone="blush">Sweets</Badge>
          <Badge tone="lavender">Premium</Badge>
          <Badge tone="butter">Save 10%</Badge>
          <Badge tone="sage">Available</Badge>
          <Badge tone="outline">Outline</Badge>
        </div>
        <div style={row}>
          <Price amount="340.000" original="400.000" />
          <Price amount="18.000" unit="per kg" />
          <Rating rating={4.8} count={24} />
          <Rating rating={null} />
        </div>
      </Section>

      <Section title="Menu, toast, modal, drawer">
        <div style={row}>
          <Dropdown triggerClassName="fx-btn fx-btn--ghost" trigger="Open menu" label="Example menu">
            <MenuItem onClick={() => toast.show('First item chosen')}>First item</MenuItem>
            <MenuItem onClick={() => toast.show('Second item chosen')}>Second item</MenuItem>
            <MenuSeparator />
            <MenuItem danger onClick={() => toast.error('Danger item chosen')}>Danger item</MenuItem>
          </Dropdown>
          <Button variant="ghost" onClick={() => toast.show('Added to your bag', { action: { label: 'View bag', onClick: () => {} } })}>Show toast</Button>
          <Button variant="ghost" onClick={() => toast.error('Something went wrong. Please try again.')}>Error toast</Button>
          <Button variant="ghost" onClick={() => setModal('center')}>Open modal</Button>
          <Button variant="ghost" onClick={() => setModal('drawer')}>Open drawer</Button>
        </div>
        <Modal open={modal !== null} onClose={() => setModal(null)} title={modal === 'drawer' ? 'Provider details' : 'Example dialog'} placement={modal ?? 'center'}>
          <p className="fx-text">Focus stays inside; Escape or the overlay closes it.</p>
          <div style={row}><Button onClick={() => setModal(null)}>Done</Button><Button variant="ghost" onClick={() => setModal(null)}>Cancel</Button></div>
        </Modal>
      </Section>

      <Section title="Cards">
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(260px, 1fr))', gap: 'var(--fx-s5)' }}>
          <ServiceTile service={SAMPLE_SERVICE} to="#top" showFavorite={false} />
          <ServiceTile
            service={SAMPLE_SERVICE}
            showFavorite={false}
            description="Two-tier vanilla cake with a personalised topper."
            actions={<Button size="sm" variant="ghost">Replace</Button>}
          />
          <div style={{ display: 'grid', alignContent: 'start', gap: 'var(--fx-s3)' }}>
            <ProviderCard provider={SAMPLE_PROVIDER} onOpen={() => setModal('drawer')} showFavorite={false} />
            <p className="fx-muted" style={{ fontSize: 'var(--fx-text-xs)', margin: 0 }}>Sample data ({pick(SAMPLE_PROVIDER, 'name')}); favorite hearts are hidden on samples.</p>
          </div>
        </div>
      </Section>

      <Section title="Loading, empty, error">
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: 'var(--fx-s5)' }}>
          <div className="fx-card" style={{ padding: 'var(--fx-s4)', display: 'grid', gap: 'var(--fx-s3)' }}>
            <Skeleton height={140} radius={12} />
            <Skeleton width="70%" height={20} />
            <Skeleton width="40%" />
          </div>
          <div className="fx-card"><StateBlock icon={<HeartIcon />} title="No favorites yet" text="Tap the heart on any service to keep it here." action={<Button size="sm">Explore services</Button>} /></div>
          <div className="fx-card"><StateBlock tone="error" icon="!" title="Something went wrong" text="Please try again." action={<Button size="sm" variant="ghost">Try again</Button>} /></div>
        </div>
      </Section>
    </div>
  )
}
