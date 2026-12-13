import {
    CtaSection,
    FeaturedCardsSection,
    ImageSection,
    ImageTextSection,
    PartnerLogosSection,
    RichTextSection,
    StatsSection,
} from '@/components/sections/ContentSections';
import { HeroSection } from '@/components/sections/HeroSection';
import {
    ContactSection,
    GallerySection,
    PeopleSection,
    TabsSection,
} from '@/components/sections/InteractiveSections';
import { ArticlesSection, DirectorySection } from '@/components/sections/ListingSections';
import type { PageSection } from '@/types';

interface SectionRendererProps {
    section: PageSection;
    isPrimaryHeading?: boolean;
}

/**
 * Maps a stored section type to its reusable React component.
 */
export function SectionRenderer({ section, isPrimaryHeading = false }: SectionRendererProps) {
    const content = section.content ?? {};

    switch (section.type) {
        case 'hero':
            return <HeroSection content={content} />;
        case 'rich_text':
            return <RichTextSection content={content} isPrimaryHeading={isPrimaryHeading} />;
        case 'image':
            return <ImageSection content={content} />;
        case 'image_text':
            return <ImageTextSection content={content} isPrimaryHeading={isPrimaryHeading} />;
        case 'stats':
            return <StatsSection content={content} isPrimaryHeading={isPrimaryHeading} />;
        case 'featured_cards':
            return <FeaturedCardsSection content={content} isPrimaryHeading={isPrimaryHeading} />;
        case 'partner_logos':
            return <PartnerLogosSection content={content} isPrimaryHeading={isPrimaryHeading} />;
        case 'cta':
            return <CtaSection content={content} isPrimaryHeading={isPrimaryHeading} />;
        case 'gallery':
            return <GallerySection content={content} isPrimaryHeading={isPrimaryHeading} />;
        case 'tabs':
            return <TabsSection content={content} isPrimaryHeading={isPrimaryHeading} />;
        case 'articles':
            return <ArticlesSection content={content} isPrimaryHeading={isPrimaryHeading} />;
        case 'directory':
            return <DirectorySection content={content} isPrimaryHeading={isPrimaryHeading} />;
        case 'people':
            return <PeopleSection content={content} isPrimaryHeading={isPrimaryHeading} />;
        case 'contact':
            return <ContactSection content={content} isPrimaryHeading={isPrimaryHeading} />;
        default:
            return null;
    }
}
