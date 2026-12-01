document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('rosterModal');
    const modalTitle = document.getElementById('modalTitle');
    const modalBody = document.getElementById('modalBody');
    const modalClose = document.getElementById('modalClose');
    const backdrop = modal ? modal.querySelector('.modal-backdrop') : null;

    function escapeHtml(str) {
        if (!str) return '-';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    document.querySelectorAll('.btn-detail').forEach((btn) => {
        btn.addEventListener('click', () => {
            const raw = btn.getAttribute('data-team');
            if (!raw || !modal) return;
            const team = JSON.parse(raw);

            modalTitle.textContent = `[${team.squad_tag}] ${team.team_name}`;
            modalBody.innerHTML = `
                <p><strong>Kapten:</strong> ${escapeHtml(team.captain_name)}<br>
                <strong>WhatsApp:</strong> ${escapeHtml(team.captain_phone)}<br>
                <strong>Email:</strong> ${escapeHtml(team.captain_email)}<br>
                <strong>Tier Rank:</strong> ${escapeHtml(team.rank_tier)} &bull;
                <strong>Status:</strong> ${escapeHtml(team.status)}</p>
                <ul class="roster-list">
                    <li><strong>Pemain 1 (Kapten):</strong> ${escapeHtml(team.player1)}</li>
                    <li><strong>Pemain 2:</strong> ${escapeHtml(team.player2)}</li>
                    <li><strong>Pemain 3:</strong> ${escapeHtml(team.player3)}</li>
                    <li><strong>Pemain 4:</strong> ${escapeHtml(team.player4)}</li>
                    <li><strong>Pemain 5:</strong> ${escapeHtml(team.player5)}</li>
                    <li><strong>Cadangan:</strong> ${escapeHtml(team.player_sub || 'Tidak ada')}</li>
                </ul>
            `;
            modal.classList.add('open');
            modal.setAttribute('aria-hidden', 'false');
        });
    });

    function closeModal() {
        if (!modal) return;
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
    }

    if (modalClose) modalClose.addEventListener('click', closeModal);
    if (backdrop) backdrop.addEventListener('click', closeModal);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeModal();
    });
});

