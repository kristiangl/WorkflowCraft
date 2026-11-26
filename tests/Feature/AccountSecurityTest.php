<?php

namespace Tests\Feature;

use App\Models\User;
use CBOR\ByteStringObject;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\TextStringObject;
use CBOR\UnsignedIntegerObject;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_authenticator_and_single_use_recovery_codes_protect_password_sign_in(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $this->actingAs($user)->get(route('account.security'))->assertRedirect(route('password.confirm'));
        $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect(route('account.security'));
        $this->get(route('account.security'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->from(route('account.security'))->post(route('two-factor.enable'))->assertRedirect(route('account.security'));

        $user = $user->fresh();
        $secret = decrypt($user->two_factor_secret);
        $this->assertNotSame($secret, $user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);
        $this->get(route('account.security'))->assertOk()->assertSee('Scan this code');
        $code = (new Google2FA)->getCurrentOtp($secret);
        $this->post(route('two-factor.confirm'), ['code' => $code])->assertRedirect();

        $user = $user->fresh();
        $this->assertNotNull($user->two_factor_confirmed_at);
        $recovery = $user->recoveryCodes()[0];
        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->passwordChallenge($user);
        $this->post(route('two-factor.login.store'), ['recovery_code' => $recovery])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotContains($recovery, $user->fresh()->recoveryCodes());

        $this->post(route('logout'));
        $this->passwordChallenge($user);
        $this->post(route('two-factor.login.store'), ['recovery_code' => $recovery])->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_passkey_challenges_require_user_verification_and_registration_requires_recent_proof(): void
    {
        $this->getJson(route('passkey.login-options'))->assertOk()->assertJsonPath('options.userVerification', 'required');
        $this->postJson(route('passkey.login'), ['credential' => []])->assertUnprocessable();
        $this->assertGuest();

        $user = User::factory()->create(['is_active' => true, 'password' => Hash::make('password')]);
        $this->actingAs($user)->getJson(route('passkey.registration-options'))->assertStatus(423);
        $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect();
        $this->getJson(route('passkey.registration-options'))->assertOk()
            ->assertJsonPath('options.authenticatorSelection.userVerification', 'required');
    }

    public function test_inactive_account_cannot_sign_in_by_password(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_passkey_can_register_sign_in_and_be_revoked(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $this->actingAs($user)->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect();

        $creation = $this->getJson(route('passkey.registration-options'))->assertOk()->json('options');
        $opensslConfig = tempnam(sys_get_temp_dir(), 'workflowcraft-openssl-');
        file_put_contents($opensslConfig, "[ req ]\ndefault_bits = 2048\n");
        try {
            $privateKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'config' => $opensslConfig]);
        } finally {
            unlink($opensslConfig);
        }
        $this->assertNotFalse($privateKey);
        $publicKey = openssl_pkey_get_details($privateKey)['ec'];
        $id = random_bytes(32);
        $credential = ['id' => Base64UrlSafe::encodeUnpadded($id), 'rawId' => Base64UrlSafe::encodeUnpadded($id),
            'type' => 'public-key', 'clientExtensionResults' => (object) []];
        $rpHash = hash('sha256', $creation['rp']['id'], true);

        $cose = MapObject::create()
            ->add(UnsignedIntegerObject::create(1), UnsignedIntegerObject::create(2))
            ->add(UnsignedIntegerObject::create(3), NegativeIntegerObject::create(-7))
            ->add(NegativeIntegerObject::create(-1), UnsignedIntegerObject::create(1))
            ->add(NegativeIntegerObject::create(-2), ByteStringObject::create(str_pad($publicKey['x'], 32, "\0", STR_PAD_LEFT)))
            ->add(NegativeIntegerObject::create(-3), ByteStringObject::create(str_pad($publicKey['y'], 32, "\0", STR_PAD_LEFT)));

        $authData = $rpHash.chr(0x45).pack('N', 0).str_repeat("\0", 16).pack('n', strlen($id)).$id.(string) $cose;
        $attestation = MapObject::create()
            ->add(TextStringObject::create('fmt'), TextStringObject::create('none'))
            ->add(TextStringObject::create('attStmt'), MapObject::create())
            ->add(TextStringObject::create('authData'), ByteStringObject::create($authData));
        $this->postJson(route('passkey.store'), [
            'name' => 'Synthetic authenticator',
            'credential' => $credential + ['response' => [
                'clientDataJSON' => Base64UrlSafe::encodeUnpadded($this->clientData('webauthn.create', $creation['challenge'])),
                'attestationObject' => Base64UrlSafe::encodeUnpadded((string) $attestation),
            ]],
        ])->assertSuccessful();
        $saved = $user->passkeys()->sole();

        $this->post(route('logout'));
        $challenge = $this->getJson(route('passkey.login-options'))->assertOk()->json('options.challenge');
        $clientData = $this->clientData('webauthn.get', $challenge);
        $authData = $rpHash.chr(0x05).pack('N', 1);
        $this->assertTrue(openssl_sign($authData.hash('sha256', $clientData, true), $signature, $privateKey, OPENSSL_ALGO_SHA256));
        $this->postJson(route('passkey.login'), ['credential' => $credential + ['response' => [
            'authenticatorData' => Base64UrlSafe::encodeUnpadded($authData),
            'clientDataJSON' => Base64UrlSafe::encodeUnpadded($clientData),
            'signature' => Base64UrlSafe::encodeUnpadded($signature),
            'userHandle' => $creation['user']['id'],
        ]]])->assertOk();
        $this->assertAuthenticatedAs($user);

        $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect();
        $this->delete(route('passkey.destroy', $saved))->assertRedirect();
        $this->assertDatabaseCount('passkeys', 0);
    }

    private function clientData(string $type, string $challenge): string
    {
        return json_encode(['type' => $type, 'challenge' => $challenge,
            'origin' => config('fortify.passkeys.allowed_origins')[0], 'crossOrigin' => false], JSON_THROW_ON_ERROR);
    }

    private function passwordChallenge(User $user): void
    {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
    }
}
