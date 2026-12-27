const RexweSecureAPI = (() => {
    let publicKeyPromise;

    async function getPublicKey() {
        if (!publicKeyPromise) {
            publicKeyPromise = fetch('/api/public_key.php', {
                cache: 'no-store',
                credentials: 'same-origin'
            }).then(async r => {
                if (!r.ok) throw new Error('Sunucu anahtarı alınamadı');
                const j = await r.json();
                if (!j.ok || !j.public_key) throw new Error('Public key hatalı');

                const pem = j.public_key
                    .replace(/-----BEGIN PUBLIC KEY-----/g, '')
                    .replace(/-----END PUBLIC KEY-----/g, '')
                    .replace(/\s/g, '');

                const binary = Uint8Array.from(atob(pem), c => c.charCodeAt(0));

                return crypto.subtle.importKey(
                    'spki',
                    binary,
                    {name: 'RSA-OAEP', hash: 'SHA-1'},
                    false,
                    ['encrypt']
                );
            });
        }
        return publicKeyPromise;
    }

    function b64(bytes) {
        let s = '';
        for (const b of new Uint8Array(bytes)) s += String.fromCharCode(b);
        return btoa(s);
    }

    async function request(payload) {
        if (!window.isSecureContext && location.hostname !== 'localhost' &&
            location.hostname !== '127.0.0.1') {
            throw new Error('HTTPS bağlantısı gerekli');
        }

        const rsa = await getPublicKey();
        const rawKey = crypto.getRandomValues(new Uint8Array(32));

        const aes = await crypto.subtle.importKey(
            'raw', rawKey, 'AES-GCM', false, ['encrypt','decrypt']
        );

        const iv = crypto.getRandomValues(new Uint8Array(12));
        const plain = new TextEncoder().encode(JSON.stringify(payload));

        const encrypted = await crypto.subtle.encrypt(
            {name:'AES-GCM',iv,tagLength:128},
            aes,
            plain
        );

        const wrappedKey = await crypto.subtle.encrypt(
            {name:'RSA-OAEP'},
            rsa,
            rawKey
        );

        const response = await fetch('/api.php', {
            method:'POST',
            credentials:'same-origin',
            cache:'no-store',
            headers:{'Content-Type':'application/json'},
            body:JSON.stringify({
                key:b64(wrappedKey),
                iv:b64(iv),
                data:b64(encrypted)
            })
        });

        const envelope = await response.json();

        if (!envelope.iv || !envelope.data) {
            throw new Error(envelope.error || 'Şifreli sunucu yanıtı alınamadı');
        }

        const responseIV = Uint8Array.from(atob(envelope.iv), c => c.charCodeAt(0));
        const responseData = Uint8Array.from(atob(envelope.data), c => c.charCodeAt(0));

        const decrypted = await crypto.subtle.decrypt(
            {name:'AES-GCM',iv:responseIV,tagLength:128},
            aes,
            responseData
        );

        return {
            httpOk:response.ok,
            data:JSON.parse(new TextDecoder().decode(decrypted))
        };
    }

    return {request};
})();