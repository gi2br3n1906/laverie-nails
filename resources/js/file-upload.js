export default function fileUpload() {
    return {
        files: [],
        dragging: false,
        dropError: '',

        sync() {
            this.revokePreviews();
            this.dropError = '';
            this.files = Array.from(this.$refs.input.files, (file) => ({
                name: file.name,
                size: this.formatSize(file.size),
                url: file.type.startsWith('image/') ? URL.createObjectURL(file) : null,
            }));
        },

        drop(event) {
            this.dragging = false;
            this.dropError = '';
            const input = this.$refs.input;
            const files = Array.from(event.dataTransfer.files);
            if (files.length === 0) return;

            if (!input.multiple && files.length > 1) {
                this.dropError = 'Pilih satu file saja.';
                return;
            }

            const accepted = input.accept.toLowerCase().split(',').map((type) => type.trim()).filter(Boolean);
            if (accepted.length && files.some((file) => !accepted.some((type) => {
                if (type.startsWith('.')) return file.name.toLowerCase().endsWith(type);
                if (type.endsWith('/*')) return file.type.toLowerCase().startsWith(type.slice(0, -1));
                return file.type.toLowerCase() === type;
            }))) {
                this.dropError = 'Format file tidak didukung.';
                return;
            }

            try {
                const transfer = new DataTransfer();
                files.forEach((file) => transfer.items.add(file));
                input.files = transfer.files;
            } catch {
                this.dropError = 'Gunakan tombol pilih file untuk mengunggah.';
                return;
            }

            input.dispatchEvent(new Event('change', { bubbles: true }));
        },

        reset() {
            this.$refs.input.value = '';
            this.$refs.input.dispatchEvent(new Event('change', { bubbles: true }));
            this.$refs.input.focus();
        },

        revokePreviews() {
            this.files.forEach(({ url }) => {
                if (url) URL.revokeObjectURL(url);
            });
        },

        destroy() {
            this.revokePreviews();
        },

        formatSize(bytes) {
            const megabyte = 1024 * 1024;
            const size = bytes >= megabyte ? bytes / megabyte : bytes / 1024;
            return `${size.toLocaleString('id-ID', { maximumFractionDigits: 1 })} ${bytes >= megabyte ? 'MB' : 'KB'}`;
        },
    };
}
