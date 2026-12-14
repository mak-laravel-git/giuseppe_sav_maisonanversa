import { useForm } from '@inertiajs/react';
import { Loader2, Pencil } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import communityPostsRoutes from '@/routes/admin/community/posts';

interface PostEditDialogProps {
    postId: string;
    content: string;
}

export function PostEditDialog({ postId, content }: PostEditDialogProps) {
    const { t } = useTranslation();
    const locale = wayfinderLocale();
    const [open, setOpen] = useState(false);
    const [wasOpen, setWasOpen] = useState(false);

    const form = useForm(
        communityPostsRoutes.update({
            locale,
            communityPost: Number(postId),
        }),
        { content },
    );

    // Reset the form to the latest content each time the dialog opens.
    // Adjusted during render rather than in an effect — see
    // https://react.dev/learn/you-might-not-need-an-effect#adjusting-some-state-when-a-prop-changes
    if (open !== wasOpen) {
        setWasOpen(open);

        if (open) {
            form.setData('content', content);
        }
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit({
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    }

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline" size="sm" type="button">
                    <Pencil className="h-3.5 w-3.5" />
                    {t('Edit')}
                </Button>
            </DialogTrigger>
            <DialogContent
                className="admin-kit sm:max-w-lg"
                onOpenAutoFocus={(event) => event.preventDefault()}
            >
                <DialogHeader>
                    <DialogTitle>{t('Edit post')}</DialogTitle>
                    <DialogDescription className="text-muted-foreground">
                        {t(
                            'Change the source text of your message. Translations are updated automatically.',
                        )}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="post-content">{t('Content')}</Label>
                        <Textarea
                            id="post-content"
                            value={form.data.content}
                            onChange={(event) =>
                                form.setData('content', event.target.value)
                            }
                            className="min-h-32 resize-y"
                            maxLength={2000}
                        />
                        <InputError message={form.errors.content} />
                    </div>

                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? (
                                <Loader2 className="h-4 w-4 animate-spin" />
                            ) : null}
                            {t('Save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
