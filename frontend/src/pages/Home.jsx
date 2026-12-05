import ImmersiveHero from '../components/home/ImmersiveHero.jsx'
import {
  MemoriesSection,
  PackagesSection,
  PlannerSection,
  ReviewsSection,
  ServicesSection,
  WhySection,
} from '../components/home/HomeSections.jsx'

/*
 * Homepage — approved section order (do not reorder):
 * Header · Immersive Hero · Explore Our Services · Curated Packages · AI Event Planner ·
 * Create Your Special Memory · Customer Reviews · Why Choose Fiesta? · Footer.
 * Header and Footer come from the shared layout (App.jsx).
 */
export default function Home() {
  return (
    <>
      <ImmersiveHero />
      <ServicesSection />
      <PackagesSection />
      <PlannerSection />
      <MemoriesSection />
      <ReviewsSection />
      <WhySection />
    </>
  )
}
