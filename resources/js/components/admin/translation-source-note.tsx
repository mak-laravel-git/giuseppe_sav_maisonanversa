import { useTranslation } from 'react-i18next';

/**
 * Explains, for the active language tab, which fields were written in that
 * language (the source of their translations) and which are translations.
 */
export function TranslationSourceNote({ fields }: { fields: string[] }) {
    const { t } = useTranslation();

    return (
        <p className="text-sm text-muted-foreground">
            {fields.length > 0
                ? t(
                      'Written in this language and never machine translated here: {{fields}}. Saving one only updates this text; use Retranslate on the other languages to refresh their translations.',
                      { fields: fields.join(', ') },
                  )
                : t(
                      'Every field on this tab is a translation. Saving here never calls DeepL; Retranslate regenerates this language with DeepL.',
                  )}
        </p>
    );
}
