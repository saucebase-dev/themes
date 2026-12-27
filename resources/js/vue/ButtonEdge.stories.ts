import preview from '@/.storybook/preview';
import { Button } from '@/components/ui/button';
import '@modules/themes/resources/css/app.css';
import { expect, waitFor } from 'storybook/test';

/** Every button variant in one row, under a wrapper that sets `--button-edge`. */
const row = (edge: string) => () => ({
    components: { Button },
    setup: () => ({ style: { '--button-edge': edge } }),
    template: `
        <div class="flex flex-wrap gap-3 p-6" :style="style">
            <Button>Default</Button>
            <Button variant="secondary">Secondary</Button>
            <Button variant="destructive">Destructive</Button>
            <Button variant="outline">Outline</Button>
            <Button variant="ghost">Ghost</Button>
            <Button variant="link">Link</Button>
        </div>
    `,
});

/**
 * The button edge a theme can set: `--button-edge` raises the solid variants and outline on
 * an edge that high, in a darker shade of their own colour, and a press pushes them down
 * onto it. At `0px`, buttons stay as shadcn ships them. The rule lives in the themes module and
 * keys on the `data-slot` and `data-variant` that shadcn's Button renders, so core's button
 * stays as shadcn ships it.
 */
const meta = preview.meta({
    title: 'Themes/ButtonEdge',
    component: Button,
    parameters: { a11y: { test: 'error' } },
});
export default meta;

/** The computed box-shadow of the button with this name. */
const shadowOf = (
    canvas: {
        getByRole: (role: 'button', options: { name: string }) => HTMLElement;
    },
    name: string,
) => getComputedStyle(canvas.getByRole('button', { name })).boxShadow;

/** A theme set `--button-edge: 3px`: solid and outline buttons stand on it; ghost and link don't. */
export const Raised = meta.story({
    render: row('3px'),
    play: async ({ canvas, userEvent }) => {
        for (const name of ['Default', 'Secondary', 'Destructive', 'Outline']) {
            await waitFor(() =>
                expect(shadowOf(canvas, name)).toMatch(/0px 3px 0px 0px/),
            );
        }
        await expect(shadowOf(canvas, 'Ghost')).not.toMatch(/0px 3px 0px/);
        await expect(shadowOf(canvas, 'Link')).not.toMatch(/0px 3px 0px/);

        // shadcn draws the focus ring as a box-shadow too: the edge joins it, never replaces it.
        await userEvent.tab();
        await waitFor(() =>
            expect(shadowOf(canvas, 'Default')).toMatch(/0px 0px 0px 3px/),
        );
        await expect(shadowOf(canvas, 'Default')).toMatch(/0px 3px 0px 0px/);
    },
});

/** A theme set `--button-edge: 0px`: buttons look as shadcn ships them, outline keeps its small shadow. */
export const Flat = meta.story({
    render: row('0px'),
    play: async ({ canvas, canvasElement }) => {
        await expect(shadowOf(canvas, 'Default')).not.toMatch(/0px 3px 0px/);

        // The active theme's own small shadow: each theme sets its own.
        const probe = canvasElement.ownerDocument.createElement('div');
        probe.style.boxShadow = 'var(--shadow-xs)';
        canvasElement.append(probe);
        const small = getComputedStyle(probe).boxShadow;
        probe.remove();

        await expect(small).toMatch(/px/);
        await waitFor(() =>
            expect(shadowOf(canvas, 'Outline')).toContain(small),
        );
    },
});
