/** A parcel's number, linked to the carrier's own page when we know it. */
export function TrackingNumber({
    number,
    url,
}: {
    number: string;
    url?: string | null;
}) {
    if (!url) {
        return <>{number}</>;
    }

    return (
        <a
            href={url}
            target="_blank"
            rel="noopener noreferrer"
            className="underline underline-offset-4"
        >
            {number}
        </a>
    );
}
