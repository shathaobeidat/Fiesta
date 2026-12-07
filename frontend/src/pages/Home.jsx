import ImmersiveHero from '../components/home/ImmersiveHero.jsx'
import {
  HowSection,
  MemoriesSection,
  OccasionsSection,
  PackagesSection,
  PlannerSection,
  ReviewsSection,
  ServicesSection,
  WhySection,
} from '../components/home/HomeSections.jsx'

/*
 * Homepage (marketplace order, 2026-12-07):
 * Immersive Hero (protected, unchanged) · Shop by Occasion · Featured Services ·
 * Curated Packages · AI Event Planner · How Fiesta Works · Celebration memories · Customer Reviews ·
 * Why Choose Fiesta? Header and Footer come from the shared layout (App.jsx).
 */
export default function Home() {
  return (
    <>
      <ImmersiveHero />
      <OccasionsSection />
      <ServicesSection />
      <PackagesSection />
      <PlannerSection />
      <HowSection />
      <MemoriesSection />
      <ReviewsSection />
      <WhySection />
    </>
  )
}
