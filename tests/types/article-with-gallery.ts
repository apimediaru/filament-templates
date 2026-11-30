function readArticle(article: Workbench.App.Data.ArticleData): string | number | null {
    switch (article.template) {
        case 'simple':
            return article.data.body;
        case 'hero':
            return article.data.headline;
        case 'gallery': {
            const key: 'gallery' = article.data.template;
            // @ts-expect-error Spatie renames the property in both JSON and TypeScript.
            article.data.imageCount;
            // @ts-expect-error Gallery data has no simple body.
            article.data.body;
            return article.data.image_count;
        }
        case null:
            return article.data;
        default: {
            const unhandled: never = article;
            return unhandled;
        }
    }
}
