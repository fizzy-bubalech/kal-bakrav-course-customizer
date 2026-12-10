import AxeBuilder from '@axe-core/playwright';
import { expect, openQuiz, requireAuth, test } from '../../helpers/quiz';
import { resetQuizAttempts } from '../../helpers/db';

/**
 * Accessibility guard for the plugin's own quiz surface.
 *
 * Scope is `.wpProQuiz_content` so theme and Elementor markup do not drown the
 * signal. Rules are limited to form semantics and ARIA, which is where the plugin
 * injects UI (number boxes, confirmation checkbox, popups).
 */
test.describe('quiz accessibility', () => {
  test.beforeEach(() => {
    requireAuth('student');
    if (process.env.E2E_STUDENT_USER) {
      resetQuizAttempts(process.env.E2E_STUDENT_USER);
    }
  });

  test('quiz form controls have labels and valid ARIA', async ({ page }) => {
    await openQuiz(page);

    const results = await new AxeBuilder({ page })
      .include('.wpProQuiz_content')
      .withRules(['label', 'form-field-multiple-labels', 'duplicate-id', 'aria-valid-attr-value'])
      .analyze();

    const messages = results.violations.map(
      (violation) => `${violation.id}: ${violation.nodes.length} node(s), ${violation.help}`,
    );

    expect(messages, messages.join('\n')).toEqual([]);
  });
});
