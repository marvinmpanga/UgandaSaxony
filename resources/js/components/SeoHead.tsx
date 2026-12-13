import { Head, usePage } from '@inertiajs/react';
import type { SeoData, SharedProps } from '@/types';

interface SeoHeadProps {
    seo?: SeoData;
    fallbackTitle?: string;
}

export function SeoHead({ seo: explicitSeo, fallbackTitle }: SeoHeadProps) {
    const sharedSeo = usePage<SharedProps>().props.seo;
    const seo = explicitSeo ?? sharedSeo;

    if (!seo) {
        return <Head title={fallbackTitle} />;
    }

    const { og, twitter, json_ld: jsonLdList } = seo;

    return (
        <Head title={seo.title}>
            <meta head-key="description" name="description" content={seo.description} />
            <meta head-key="robots" name="robots" content={seo.robots} />
            {seo.canonical && <link head-key="canonical" rel="canonical" href={seo.canonical} />}

            <meta head-key="og:type" property="og:type" content={og.type} />
            <meta head-key="og:site_name" property="og:site_name" content={og.site_name} />
            <meta head-key="og:locale" property="og:locale" content={og.locale} />
            <meta head-key="og:title" property="og:title" content={og.title} />
            <meta head-key="og:description" property="og:description" content={og.description} />
            {og.url && <meta head-key="og:url" property="og:url" content={og.url} />}
            {og.image && <meta head-key="og:image" property="og:image" content={og.image} />}
            {og.image_alt && <meta head-key="og:image:alt" property="og:image:alt" content={og.image_alt} />}
            {og.published_time && (
                <meta head-key="article:published_time" property="article:published_time" content={og.published_time} />
            )}
            {og.modified_time && (
                <meta head-key="article:modified_time" property="article:modified_time" content={og.modified_time} />
            )}
            {og.section && <meta head-key="article:section" property="article:section" content={og.section} />}

            <meta head-key="twitter:card" name="twitter:card" content={twitter.card} />
            {twitter.site && <meta head-key="twitter:site" name="twitter:site" content={twitter.site} />}
            <meta head-key="twitter:title" name="twitter:title" content={twitter.title} />
            <meta head-key="twitter:description" name="twitter:description" content={twitter.description} />
            {twitter.image && <meta head-key="twitter:image" name="twitter:image" content={twitter.image} />}
            {twitter.image_alt && <meta head-key="twitter:image:alt" name="twitter:image:alt" content={twitter.image_alt} />}

            {jsonLdList.map((schema, index) => (
                <script
                    key={index}
                    head-key={`json-ld-${index}`}
                    type="application/ld+json"
                    dangerouslySetInnerHTML={{
                        __html: JSON.stringify(schema).replace(/</g, '\\u003c'),
                    }}
                />
            ))}
        </Head>
    );
}
