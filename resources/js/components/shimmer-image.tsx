import React, { useEffect, useRef, useState } from 'react';

interface ShimmerImageProps extends React.ImgHTMLAttributes<HTMLImageElement> {
    containerClassName?: string;
    shimmerDark?: boolean;
}

export default function ShimmerImage({
    src,
    alt = '',
    className = '',
    containerClassName = '',
    shimmerDark = false,
    onLoad,
    onError,
    ...props
}: ShimmerImageProps) {
    const imgRef = useRef<HTMLImageElement | null>(null);
    const [loaded, setLoaded] = useState(false);

    useEffect(() => {
        if (imgRef.current?.complete && imgRef.current.naturalWidth > 0) {
            setLoaded(true);
        } else {
            setLoaded(false);
        }
    }, [src]);

    return (
        <div
            className={`relative overflow-hidden ${containerClassName}`}
        >
            {!loaded && (
                <div
                    aria-hidden="true"
                    className={`pointer-events-none absolute inset-0 ${
                        shimmerDark ? 'gpm-shimmer-dark' : 'gpm-shimmer'
                    }`}
                />
            )}
            <img
                ref={imgRef}
                src={src}
                alt={alt}
                onLoad={(e) => {
                    setLoaded(true);
                    onLoad?.(e);
                }}
                onError={(e) => {
                    setLoaded(true);
                    onError?.(e);
                }}
                className={`transition-opacity duration-300 ${
                    loaded ? 'opacity-100' : 'opacity-0'
                } ${className}`}
                {...props}
            />
        </div>
    );
}
