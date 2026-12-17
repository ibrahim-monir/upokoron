/*
 * Brand banner artwork shipped in frontend/public/banners.
 *
 * Every file carries its own headline on the left, so it is shown whole at
 * its own aspect ratio -- never stretched, never cropped through the text.
 * Width and height are the files' real pixel sizes, given to <img> so the
 * browser reserves the space before the picture arrives.
 */
export const BANNERS = {
  homeHero: { src: '/banners/banner-home-hero.webp', width: 1920, height: 822 },
  offerSale: { src: '/banners/banner-offer-sale.webp', width: 1920, height: 822 },
  codDelivery: { src: '/banners/banner-cod-delivery.webp', width: 1920, height: 809 },
  audio: { src: '/banners/banner-audio.webp', width: 1920, height: 822 },
  mobileAccessories: { src: '/banners/banner-mobile-accessories.webp', width: 1920, height: 822 },
  computerGaming: { src: '/banners/banner-computer-gaming.webp', width: 1920, height: 822 },
  cameraContent: { src: '/banners/banner-camera-content.webp', width: 1920, height: 822 },
  homeLighting: { src: '/banners/banner-home-lighting.webp', width: 1920, height: 822 },
  personalCare: { src: '/banners/banner-personal-care.webp', width: 1920, height: 822 },
  toolsElectrical: { src: '/banners/banner-tools-electrical.webp', width: 1920, height: 822 },
  components: { src: '/banners/banner-components.webp', width: 1920, height: 822 },
  accessories: { src: '/banners/banner-accessories.webp', width: 1920, height: 822 },
  powerTools: { src: '/banners/banner-power-tools.webp', width: 1920, height: 822 },
  stationery: { src: '/banners/banner-stationery.webp', width: 1920, height: 822 },
}

/** Pixel size of a banner by its URL, for slides that come from the API. */
export function bannerSize(src) {
  return Object.values(BANNERS).find((banner) => banner.src === src) ?? null
}

/*
 * The banner at the top of each category page, keyed by the category's
 * slug. A sub-category shows its parent's banner (see categoryBanner).
 *
 * Electronics and Consumer Electronics use the home hero -- its headline is
 * "Electronics for Everyone", a closer fit for a catch-all category than the
 * smart-home artwork.
 */
export const CATEGORY_BANNERS = {
  audio: BANNERS.audio,
  'mobile-accessories-main': BANNERS.mobileAccessories,
  'computer-gaming': BANNERS.computerGaming,
  'camera-content-creation': BANNERS.cameraContent,
  'home-lighting': BANNERS.homeLighting,
  'personal-care': BANNERS.personalCare,
  'tools-electrical': BANNERS.toolsElectrical,
  components: BANNERS.components,
  accessories: BANNERS.accessories,
  'power-tools': BANNERS.powerTools,
  stationery: BANNERS.stationery,
  electronics: BANNERS.homeHero,
  'consumer-electronics': BANNERS.homeHero,
}

/**
 * The banner for a category page, or null when the category has none.
 * `categories` is the shop's category tree (parents with `children`).
 */
export function categoryBanner(slug, categories) {
  if (!slug) return null
  if (CATEGORY_BANNERS[slug]) return CATEGORY_BANNERS[slug]

  const parent = (categories ?? []).find((item) =>
    item.children?.some((child) => child.slug === slug),
  )

  return parent ? CATEGORY_BANNERS[parent.slug] ?? null : null
}

/* The wide tiles row on the home page. */
export const HOME_TILES = [
  { slug: 'audio', name: 'Audio', banner: BANNERS.audio },
  { slug: 'mobile-accessories-main', name: 'Mobile & Accessories', banner: BANNERS.mobileAccessories },
  { slug: 'computer-gaming', name: 'Computer & Gaming', banner: BANNERS.computerGaming },
  { slug: 'components', name: 'Components', banner: BANNERS.components },
]
