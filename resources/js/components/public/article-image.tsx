import { cloudinaryCardSrcSet, cloudinaryCardUrl } from '@/lib/cloudinary';
import { cn } from '@/lib/utils';

const WIDTHS = [240, 360, 480, 640, 720, 960, 1280] as const;

type ArticleImageProps = {
    src: string | null;
    sizes: string;
    isPriority?: boolean;
    className?: string;
};

/**
 * Card image: always 3:2, cropped around the subject. Decorative (the title is the link text).
 *
 * Callers pass `sizes` from the layout: (100vw - 2 × gutter - grid gaps) / columns, with the gutter
 * (`--spacing-gutter`) at 1 / 1.5 / 2rem from 0 / 768 / 1024 px and the grid gap at 1.5rem from tablet,
 * capped by the 80rem container from 1280 px. `sizes` cannot read CSS variables, so the values are written out.
 */
export function ArticleImage({
    src,
    sizes,
    isPriority = false,
    className,
}: ArticleImageProps) {
    const classes = cn(
        'aspect-card bg-grey-subtle w-full rounded-sm object-cover',
        className,
    );

    if (!src) {
        return <div className={classes} />;
    }

    return (
        <img
            src={cloudinaryCardUrl(src, 960)}
            srcSet={cloudinaryCardSrcSet(src, WIDTHS)}
            sizes={sizes}
            alt=""
            width={960}
            height={640}
            loading={isPriority ? 'eager' : 'lazy'}
            fetchPriority={isPriority ? 'high' : undefined}
            decoding="async"
            className={classes}
        />
    );
}
