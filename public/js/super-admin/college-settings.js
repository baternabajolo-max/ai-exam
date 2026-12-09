document.addEventListener('DOMContentLoaded', function () {
    const modalToReopen = document.querySelector('[data-open-after-redirect]');
    if (modalToReopen) {
        bootstrap.Modal.getOrCreateInstance(modalToReopen).show();
    }

    function setFeedback(section, message, isError) {
        const feedback = section.querySelector('[data-major-feedback]');
        feedback.textContent = message;
        feedback.className = 'small mt-2 mb-0 ' + (isError ? 'text-danger' : 'text-success');
    }

    function createTag(name, removeUrl, isPending) {
        const tag = document.createElement('span');
        tag.className = 'major-tag';
        tag.dataset.majorName = name;

        if (isPending) {
            tag.dataset.pendingMajor = '';
        } else {
            tag.dataset.majorChip = '';
        }

        const label = document.createElement('span');
        label.textContent = name;
        tag.appendChild(label);

        const removeButton = document.createElement('button');
        removeButton.type = 'button';
        removeButton.className = 'major-tag-remove';
        removeButton.setAttribute('aria-label', 'Remove ' + name + ' major');
        removeButton.title = 'Remove ' + name;

        const icon = document.createElement('i');
        icon.className = 'bi bi-x-lg';
        icon.setAttribute('aria-hidden', 'true');
        removeButton.appendChild(icon);

        if (isPending) {
            removeButton.dataset.pendingMajorRemove = '';
        } else {
            removeButton.dataset.majorRemoveUrl = removeUrl;
        }

        tag.appendChild(removeButton);

        return tag;
    }

    function addPendingMajor(section, name) {
        const trimmedName = name.trim();
        if (!trimmedName) {
            return;
        }

        section.querySelector('[data-major-pending-list]').appendChild(createTag(trimmedName, null, true));
        setFeedback(section, '', false);
    }

    function updateMajorCount(section) {
        const details = section.closest('details');
        const count = details ? details.querySelector('[data-major-count]') : null;
        if (count) {
            count.textContent = section.querySelectorAll('[data-major-chip]').length;
        }
    }

    function updateEmptyMessage(section) {
        const list = section.querySelector('[data-major-list]');
        const hasMajors = list.querySelector('[data-major-chip]') !== null;
        const emptyMessage = list.querySelector('[data-major-empty]');

        if (!hasMajors && !emptyMessage) {
            const message = document.createElement('p');
            message.className = 'small text-muted mb-0';
            message.dataset.majorEmpty = '';
            message.textContent = 'No majors have been defined for this program.';
            list.appendChild(message);
        } else if (hasMajors && emptyMessage) {
            emptyMessage.remove();
        }
    }

    function responseMessage(payload, fallback) {
        if (payload.errors) {
            const errorLists = Object.values(payload.errors);
            for (const errors of errorLists) {
                if (errors.length > 0) {
                    return errors[0];
                }
            }
        }

        return payload.message || fallback;
    }

    document.addEventListener('input', function (event) {
        const input = event.target instanceof HTMLInputElement && event.target.matches('[data-major-entry]')
            ? event.target
            : null;
        if (!input || !input.value.includes(',')) {
            return;
        }

        const section = input.closest('[data-major-management]');
        const segments = input.value.split(',');
        segments.slice(0, -1).forEach(function (name) {
            addPendingMajor(section, name);
        });
        input.value = segments[segments.length - 1];
    });

    document.addEventListener('keydown', function (event) {
        const input = event.target instanceof HTMLInputElement && event.target.matches('[data-major-entry]')
            ? event.target
            : null;
        if (!input || event.key !== 'Enter') {
            return;
        }

        event.preventDefault();
        addPendingMajor(input.closest('[data-major-management]'), input.value);
        input.value = '';
    });

    document.addEventListener('click', async function (event) {
        const target = event.target instanceof Element ? event.target : null;
        const pendingRemoveButton = target ? target.closest('[data-pending-major-remove]') : null;
        if (pendingRemoveButton) {
            pendingRemoveButton.closest('[data-pending-major]').remove();

            return;
        }

        const removeButton = target ? target.closest('[data-major-remove-url]') : null;
        if (!removeButton) {
            return;
        }

        const section = removeButton.closest('[data-major-management]');
        const token = section.querySelector('input[name="_token"]')?.value;
        const chip = removeButton.closest('[data-major-chip]');
        removeButton.disabled = true;

        try {
            const response = await fetch(removeButton.dataset.majorRemoveUrl, {
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': token || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const payload = await response.json();

            if (!response.ok) {
                if (response.status === 409) {
                    const inUse = document.createElement('span');
                    inUse.className = 'major-in-use';
                    inUse.title = 'Student or academic records depend on this major';
                    inUse.textContent = 'In use';
                    removeButton.replaceWith(inUse);
                }

                setFeedback(section, responseMessage(payload, 'This major could not be removed.'), true);

                return;
            }

            chip.remove();
            updateMajorCount(section);
            updateEmptyMessage(section);
            setFeedback(section, payload.message, false);

            const nextRemoveButton = section.querySelector('[data-major-remove-url]');
            (nextRemoveButton || section.querySelector('[data-major-entry]')).focus();
        } catch (error) {
            setFeedback(section, 'This major could not be removed. Please try again.', true);
            removeButton.disabled = false;
        }
    });

    document.addEventListener('submit', async function (event) {
        const form = event.target instanceof Element ? event.target.closest('[data-major-form]') : null;
        if (!form) {
            return;
        }

        event.preventDefault();
        const section = form.closest('[data-major-management]');
        const input = form.querySelector('[data-major-entry]');
        const pendingList = form.querySelector('[data-major-pending-list]');
        if (input.value.trim()) {
            addPendingMajor(section, input.value);
            input.value = '';
        }

        const pendingTags = Array.from(pendingList.querySelectorAll('[data-pending-major]'));
        const majorNames = pendingTags.map(function (tag) {
            return tag.dataset.majorName;
        });
        if (majorNames.length === 0) {
            setFeedback(section, 'Enter at least one major name before saving.', true);
            input.focus();

            return;
        }

        const saveButton = form.querySelector('[data-major-save]');
        const originalLabel = saveButton.textContent;
        saveButton.disabled = true;
        saveButton.textContent = 'Saving...';
        setFeedback(section, '', false);

        const body = new FormData();
        body.append('_token', form.querySelector('input[name="_token"]').value);
        majorNames.forEach(function (name) {
            body.append('major_names[]', name);
        });

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: body,
            });
            const payload = await response.json();

            if (!response.ok) {
                setFeedback(section, responseMessage(payload, 'Majors could not be saved.'), true);

                return;
            }

            const majorList = section.querySelector('[data-major-list]');
            payload.majors.forEach(function (major) {
                majorList.appendChild(createTag(major.name, major.remove_url, false));
            });
            pendingList.replaceChildren();
            updateMajorCount(section);
            updateEmptyMessage(section);
            setFeedback(section, payload.message, false);
        } catch (error) {
            setFeedback(section, 'Majors could not be saved. Please try again.', true);
        } finally {
            saveButton.disabled = false;
            saveButton.textContent = originalLabel;
        }
    });
});
