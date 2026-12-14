try {
    const mode = localStorage.getItem('2046-mode');
    if (mode === 'light' || mode === 'dark') document.documentElement.dataset.mode = mode;
} catch {
    // The browser may deny storage in private sessions.
}
