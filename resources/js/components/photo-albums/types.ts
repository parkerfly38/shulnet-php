export interface Album {
    id: number;
    title: string;
    slug: string;
    description: string | null;
    members_only: boolean;
    is_published: boolean;
}

export interface ListedAlbum extends Album {
    photos_count: number;
    cover: string | null;
}

export interface Photo {
    id: number;
    name: string;
    caption: string | null;
    alt: string;
    width: number | null;
    height: number | null;
    thumb: string;
    full: string;
}
