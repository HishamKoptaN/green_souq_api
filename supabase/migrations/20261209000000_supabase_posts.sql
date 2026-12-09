-- Social posts stored in Supabase; Firebase remains responsible for identity.
CREATE TABLE IF NOT EXISTS public.supabase_posts (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id bigint NOT NULL,
    content text NOT NULL DEFAULT '' CHECK (char_length(content) <= 5000),
    media jsonb NOT NULL DEFAULT '[]'::jsonb CHECK (jsonb_typeof(media) = 'array'),
    likes_count integer NOT NULL DEFAULT 0 CHECK (likes_count >= 0),
    comments_count integer NOT NULL DEFAULT 0 CHECK (comments_count >= 0),
    shares_count integer NOT NULL DEFAULT 0 CHECK (shares_count >= 0),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS public.supabase_post_likes (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    post_id bigint NOT NULL REFERENCES public.supabase_posts(id) ON DELETE CASCADE,
    user_id bigint NOT NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE (post_id, user_id)
);

CREATE INDEX IF NOT EXISTS supabase_posts_created_at_id_idx
    ON public.supabase_posts (created_at DESC, id DESC);
CREATE INDEX IF NOT EXISTS supabase_posts_user_id_created_at_idx
    ON public.supabase_posts (user_id, created_at DESC, id DESC);
CREATE INDEX IF NOT EXISTS supabase_post_likes_user_id_post_id_idx
    ON public.supabase_post_likes (user_id, post_id);

ALTER TABLE public.supabase_posts ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.supabase_posts FORCE ROW LEVEL SECURITY;
ALTER TABLE public.supabase_post_likes ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.supabase_post_likes FORCE ROW LEVEL SECURITY;

REVOKE ALL ON TABLE public.supabase_posts FROM PUBLIC, anon, authenticated;
REVOKE ALL ON TABLE public.supabase_post_likes FROM PUBLIC, anon, authenticated;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.supabase_posts TO service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.supabase_post_likes TO service_role;
GRANT USAGE, SELECT ON SEQUENCE public.supabase_posts_id_seq TO service_role;
GRANT USAGE, SELECT ON SEQUENCE public.supabase_post_likes_id_seq TO service_role;

CREATE OR REPLACE FUNCTION public.toggle_supabase_post_like(
    p_post_id bigint,
    p_user_id bigint
)
RETURNS boolean
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = public
AS $$
DECLARE
    v_liked boolean;
BEGIN
    PERFORM 1 FROM public.supabase_posts WHERE id = p_post_id FOR UPDATE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'post_not_found' USING ERRCODE = 'P0002';
    END IF;

    IF EXISTS (
        SELECT 1 FROM public.supabase_post_likes
        WHERE post_id = p_post_id AND user_id = p_user_id
    ) THEN
        DELETE FROM public.supabase_post_likes
        WHERE post_id = p_post_id AND user_id = p_user_id;
        UPDATE public.supabase_posts
        SET likes_count = GREATEST(likes_count - 1, 0), updated_at = now()
        WHERE id = p_post_id;
        v_liked := false;
    ELSE
        INSERT INTO public.supabase_post_likes (post_id, user_id)
        VALUES (p_post_id, p_user_id);
        UPDATE public.supabase_posts
        SET likes_count = likes_count + 1, updated_at = now()
        WHERE id = p_post_id;
        v_liked := true;
    END IF;

    RETURN v_liked;
END;
$$;

REVOKE ALL ON FUNCTION public.toggle_supabase_post_like(bigint, bigint) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.toggle_supabase_post_like(bigint, bigint) TO service_role;
