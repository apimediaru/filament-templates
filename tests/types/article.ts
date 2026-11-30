function readArticle(article: Workbench.App.Data.ArticleData): string | null {
    const title: string = article.title;

    switch (article.template) {
        case 'simple': {
            const key: 'simple' = article.data.template;
            // @ts-expect-error The hero headline is unavailable in a simple article.
            article.data.headline;
            return article.data.body;
        }
        case 'hero': {
            const key: 'hero' = article.data.template;
            // @ts-expect-error The simple body is unavailable in a hero article.
            article.data.body;
            return article.data.headline;
        }
        case null: {
            const data: null = article.data;
            return data;
        }
        default: {
            const unhandled: never = article;
            return unhandled;
        }
    }
}

// @ts-expect-error A selected template must have data.
const invalidArticle: Workbench.App.Data.ArticleData = { id: 1, title: 'Invalid', template: 'simple', data: null };
