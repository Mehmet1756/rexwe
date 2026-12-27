(function () {
    const CHAT_INTERVAL_MS = 25000;
    let chatTimer = null;
    let isFetching = false;

    function isSafeImageUrl(url) {
        if (typeof url !== 'string' || !url.trim()) return false;
        const trimmed = url.trim();
        return trimmed.startsWith('/') || trimmed.startsWith('https://') || trimmed.startsWith('http://');
    }

    function renderChatMessages(container, messages) {
        if (!container || !Array.isArray(messages)) return;
        const frag = document.createDocumentFragment();
        for (const msg of messages) {
            const item = document.createElement('div');
            item.className = 'chat-msg';

            const head = document.createElement('div');
            head.className = 'chat-msg-head';

            const userEl = document.createElement('strong');
            userEl.textContent = msg.username ?? 'Kullanıcı';
            head.appendChild(userEl);

            if (msg.created_at) {
                const timeEl = document.createElement('span');
                timeEl.className = 'chat-msg-time';
                timeEl.textContent = ' · ' + msg.created_at;
                head.appendChild(timeEl);
            }

            const bodyEl = document.createElement('div');
            bodyEl.className = 'chat-msg-body';
            bodyEl.textContent = msg.message ?? '';

            item.appendChild(head);
            item.appendChild(bodyEl);

            if (isSafeImageUrl(msg.image)) {
                const img = document.createElement('img');
                img.src = msg.image.trim();
                img.alt = 'Sohbet görseli';
                img.loading = 'lazy';
                img.className = 'chat-msg-img';
                item.appendChild(img);
            }
            frag.appendChild(item);
        }
        container.replaceChildren(frag);
    }

    async function fetchChatFeed() {
        if (document.hidden || isFetching) return;
        const container = document.getElementById('chat-feed') || document.querySelector('.chat-list');
        if (!container) return;

        isFetching = true;
        try {
            const res = await fetch('index.php?chat_feed=1', {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            });
            if (!res.ok) return;
            const data = await res.json();
            const list = Array.isArray(data) ? data : (data.messages ?? []);
            renderChatMessages(container, list);
        } catch (err) {
            // Geçici ağ hatası
        } finally {
            isFetching = false;
        }
    }

    function startPolling() {
        if (chatTimer) clearInterval(chatTimer);
        chatTimer = setInterval(fetchChatFeed, CHAT_INTERVAL_MS);
    }

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            fetchChatFeed();
            startPolling();
        } else if (chatTimer) {
            clearInterval(chatTimer);
            chatTimer = null;
        }
    });

    startPolling();
})();
