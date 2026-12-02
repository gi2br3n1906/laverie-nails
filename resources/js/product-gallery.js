export default function productGallery(count) {
    return {
        active: 0,
        count,
        go(index) {
            this.active = (index + this.count) % this.count;
            const track = this.$refs.track;
            track?.children[this.active]?.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
        },
        sync() {
            const track = this.$refs.track;
            if (!track) return;
            const width = track.clientWidth || 1;
            this.active = Math.max(0, Math.min(this.count - 1, Math.round(track.scrollLeft / width)));
        },
    };
}
