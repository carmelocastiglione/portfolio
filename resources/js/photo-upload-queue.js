export function photoUploadQueue(wire) {
    return {
        items: [],
        running: false,
        dragging: false,
        nextId: 0,

        enqueue(files) {
            for (const file of Array.from(files)) {
                this.items.push({
                    id: this.nextId++,
                    file,
                    name: file.name,
                    status: 'pending',
                    progress: 0,
                    message: 'In attesa',
                });
            }

            if (!this.running && this.items.some((item) => item.status === 'pending')) {
                return this.process();
            }
        },

        async process() {
            this.running = true;

            try {
                while (true) {
                    const item = this.items.find((entry) => entry.status === 'pending');

                    if (!item) {
                        break;
                    }

                    try {
                        wire.$errors.clear('photo');
                        item.status = 'uploading';
                        item.message = 'Caricamento';

                        await new Promise((resolve, reject) => {
                            wire.$upload(
                                'photo',
                                item.file,
                                resolve,
                                () => reject(new Error(wire.$errors.first('photo') || 'Caricamento non riuscito. Verifica il file e i limiti del server.')),
                                (event) => { item.progress = event.detail.progress; },
                                () => reject(new Error('Caricamento annullato.')),
                            );
                        });

                        item.status = 'processing';
                        item.message = 'Elaborazione';
                        await wire.save();

                        if (wire.$errors.has('photo')) {
                            throw new Error(wire.$errors.first('photo'));
                        }

                        item.status = 'done';
                        item.message = 'Completato';
                    } catch (error) {
                        console.error(error);
                        const processingFailed = item.status === 'processing' && !wire.$errors.has('photo');
                        item.status = 'error';
                        item.message = error instanceof Error && error.message
                            ? error.message
                            : 'Operazione non riuscita.';
                        if (processingFailed) {
                            item.message += ' Controlla se la fotografia è già stata salvata prima di riprovare.';
                        }
                    } finally {
                        item.file = null;
                    }
                }
            } finally {
                this.running = false;
            }
        },
    };
}
