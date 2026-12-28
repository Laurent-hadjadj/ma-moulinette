import { test, expect } from '../helpers/fixtures';
import { login } from '../helpers/auth';
import { resetAndSeedAfterSpec03 } from '../helpers/db';
import { USERS } from '../helpers/users';
import { totpCode } from '../helpers/totp';

/**
 * Spec 23 — Double authentification (MFA/TOTP), self-service et non obligatoire.
 *
 * Acteur : Josh (ROLE_UTILISATEUR, aucun rôle spécifique requis — la modale
 * MFA est accessible à tout utilisateur actif via "Mes informations").
 *
 * Le secret TOTP n'étant jamais exposé par l'API autrement que dans la
 * modale (clé manuelle), le code à 6 chiffres est calculé côté test avec
 * helpers/totp.ts (RFC 6238) à partir de cette clé — pas de vrai téléphone.
 */
test.describe('23 — MFA (TOTP)', () => {
  test.beforeAll(() => {
    resetAndSeedAfterSpec03();
  });

  test.setTimeout(60_000);

  test('Josh active puis désactive la double authentification', async ({ page, context }) => {
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await login(page, USERS.josh);

    await page.locator('#bouton-ouvrir-information-utilisateur').click();
    await expect(page.locator('#modal-information-utilisateur')).toBeVisible();
    await expect(page.locator('#bouton-ouvrir-mfa')).not.toContainText('activée');

    await page.locator('#bouton-ouvrir-mfa').click();
    await expect(page.locator('#modal-mfa')).toBeVisible();

    let secret = '';

    await test.step('Démarrage : QR code SVG + clé manuelle affichés', async () => {
      await page.locator('#bouton-mfa-demarrer').click();
      await expect(page.locator('#mfa-enrolement')).toBeVisible();
      await expect(page.locator('#mfa-qr-code svg')).toBeVisible();
      secret = await page.locator('#mfa-cle-manuelle').innerText();
      expect(secret.length).toBeGreaterThan(0);
    });

    await test.step('Code invalide : activation refusée', async () => {
      const cases = page.locator('#mfa-code-confirmation .otp-digit');
      for (let i = 0; i < 6; i++) {
        await cases.nth(i).fill('9');
      }
      await page.locator('#bouton-mfa-confirmer').click();
      await expect(page.locator('#mfa-message')).toContainText('invalide');
    });

    await test.step('Collage du vrai code dans la 1ère case : distribué sur les 6 cases', async () => {
      const cases = page.locator('#mfa-code-confirmation .otp-digit');
      await page.evaluate((code) => navigator.clipboard.writeText(code), totpCode(secret));
      await cases.first().click();
      await cases.first().press('ControlOrMeta+V');
      for (let i = 0; i < 6; i++) {
        await expect(cases.nth(i)).not.toHaveValue('');
      }
    });

    await test.step('Confirmation : MFA activé', async () => {
      await page.locator('#bouton-mfa-confirmer').click();
      await expect(page.locator('#mfa-etat-actif')).toBeVisible();
      await page.locator('#bouton-fermer-mfa').click();
      await expect(page.locator('#bouton-ouvrir-mfa')).toContainText('activée');
    });

    await test.step('Réaffichage mobile (375px) : les 6 cases restent visibles, pas de débordement', async () => {
      await page.setViewportSize({ width: 375, height: 812 });
      await page.locator('#bouton-ouvrir-mfa').click();
      await expect(page.locator('#modal-mfa')).toBeVisible();
      for (let i = 0; i < 6; i++) {
        await expect(page.locator('#mfa-desactiver-code .otp-digit').nth(i)).toBeVisible();
      }
      const debordement = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth);
      expect(debordement).toBe(false);
      await page.setViewportSize({ width: 1280, height: 720 });
    });

    await test.step('Désactivation par mot de passe', async () => {
      await page.locator('#mfa-desactiver-mot-de-passe').fill(USERS.josh.password);
      await page.locator('#bouton-mfa-desactiver').click();
      await expect(page.locator('#mfa-etat-inactif')).toBeVisible();
      await page.locator('#bouton-fermer-mfa').click();
      await expect(page.locator('#bouton-ouvrir-mfa')).not.toContainText('activée');
    });
  });
});
