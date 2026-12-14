export function homeImageCropper(wire, slot) {
    return {
        slot,
        url: '',
        crop: null,
        zoom: 1,
        logoWidth: 100,
        logoHeight: 100,
        uploading: false,
        uploadComplete: false,
        saving: false,
        error: '',
        imageWidth: 0,
        imageHeight: 0,
        dragStart: null,

        select(event) {
            const file = event.target.files?.[0];
            this.reset(false);
            if (file) this.url = URL.createObjectURL(file);
        },

        initialize() {
            if (!this.url) return;
            this.imageWidth = this.$refs.preview.naturalWidth;
            this.imageHeight = this.$refs.preview.naturalHeight;
            if (this.imageWidth < (this.slot === 'logo' ? 1 : 2) || this.imageHeight < (this.slot === 'about' ? 3 : 1)) {
                this.previewFailed();
                return;
            }
            this.zoom = 1;
            this.logoWidth = 100;
            this.logoHeight = 100;
            this.crop = null;
            this.resize();
        },

        previewFailed() {
            this.crop = null;
            this.error = this.slot === 'logo'
                ? 'Impossibile visualizzare il logo. Seleziona un PNG valido.'
                : 'Impossibile visualizzare questa fotografia. Seleziona un JPEG valido.';
        },

        resize() {
            if (!this.imageWidth || !this.imageHeight) return;
            const aspectHeight = this.slot === 'about' ? 3 : 1;
            const maxUnits = Math.min(Math.floor(this.imageWidth / 2), Math.floor(this.imageHeight / aspectHeight));
            const units = Math.max(1, Math.floor(maxUnits / this.zoom));
            const height = this.slot === 'logo'
                ? Math.max(1, Math.round(this.imageHeight * this.logoHeight / 100))
                : units * aspectHeight;
            const width = this.slot === 'logo'
                ? Math.max(1, Math.round(this.imageWidth * this.logoWidth / 100))
                : units * 2;
            const centerX = this.crop ? this.crop.x + this.crop.width / 2 : this.imageWidth / 2;
            const centerY = this.crop ? this.crop.y + this.crop.height / 2 : this.imageHeight / 2;
            this.crop = {
                x: Math.max(0, Math.min(this.imageWidth - width, Math.round(centerX - width / 2))),
                y: Math.max(0, Math.min(this.imageHeight - height, Math.round(centerY - height / 2))),
                width,
                height,
            };
        },

        cropStyle() {
            if (!this.crop) return {};
            return {
                left: `${this.crop.x / this.imageWidth * 100}%`,
                top: `${this.crop.y / this.imageHeight * 100}%`,
                width: `${this.crop.width / this.imageWidth * 100}%`,
                height: `${this.crop.height / this.imageHeight * 100}%`,
            };
        },

        startDrag(event) {
            if (!this.crop || event.button !== 0) return;
            event.preventDefault();
            event.currentTarget.setPointerCapture(event.pointerId);
            this.dragStart = { x: event.clientX, y: event.clientY, cropX: this.crop.x, cropY: this.crop.y };
        },

        drag(event) {
            if (!this.dragStart || !this.crop) return;
            const bounds = this.$refs.frame.getBoundingClientRect();
            this.moveTo(
                this.dragStart.cropX + (event.clientX - this.dragStart.x) * this.imageWidth / bounds.width,
                this.dragStart.cropY + (event.clientY - this.dragStart.y) * this.imageHeight / bounds.height,
            );
        },

        stopDrag(event) {
            if (event.currentTarget.hasPointerCapture(event.pointerId)) {
                event.currentTarget.releasePointerCapture(event.pointerId);
            }
            this.dragStart = null;
        },

        moveTo(x, y) {
            this.crop.x = Math.max(0, Math.min(this.imageWidth - this.crop.width, Math.round(x)));
            this.crop.y = Math.max(0, Math.min(this.imageHeight - this.crop.height, Math.round(y)));
        },

        moveWithKeyboard(event) {
            if (!this.crop) return;
            const steps = {
                ArrowLeft: [-1, 0],
                ArrowRight: [1, 0],
                ArrowUp: [0, -1],
                ArrowDown: [0, 1],
            };
            const direction = steps[event.key];
            if (!direction) return;
            event.preventDefault();
            const step = event.shiftKey ? 10 : 1;
            this.moveTo(this.crop.x + direction[0] * step, this.crop.y + direction[1] * step);
        },

        async save() {
            if (!this.crop || !this.uploadComplete || this.uploading || this.saving) return;

            this.saving = true;
            try {
                await wire.save(this.slot, { ...this.crop });
            } finally {
                this.saving = false;
            }
        },

        reset(clearInput = true) {
            if (this.url) URL.revokeObjectURL(this.url);
            if (clearInput && this.$refs?.fileInput) this.$refs.fileInput.value = '';
            this.url = '';
            this.crop = null;
            this.uploadComplete = false;
            this.error = '';
            this.imageWidth = 0;
            this.imageHeight = 0;
            this.dragStart = null;
        },

        destroy() {
            this.reset();
        },
    };
}
