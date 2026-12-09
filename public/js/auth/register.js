document.addEventListener('DOMContentLoaded', function() {
    const deptSelect = document.getElementById('department_id');
    const courseSelect = document.getElementById('course_id');
    const majorField = document.getElementById('major-field');
    const majorSelect = document.getElementById('major_id');
    const majorLoadError = document.getElementById('major-load-error');

    document.querySelectorAll('[data-toggle-password]').forEach(function(toggleButton) {
        toggleButton.addEventListener('click', function() {
            const passwordInput = document.getElementById(toggleButton.dataset.togglePassword);
            const icon = toggleButton.querySelector('i');

            if (!passwordInput || !icon) {
                return;
            }

            const isPasswordHidden = passwordInput.type === 'password';
            passwordInput.type = isPasswordHidden ? 'text' : 'password';
            icon.classList.toggle('fa-eye', isPasswordHidden);
            icon.classList.toggle('fa-eye-slash', !isPasswordHidden);
            toggleButton.setAttribute('aria-label', isPasswordHidden ? 'Hide password' : 'Show password');
            toggleButton.setAttribute('title', isPasswordHidden ? 'Hide password' : 'Show password');
        });
    });
    
    // Check if old values exist via data attributes or inline scripts if needed
    const oldDepartmentId = deptSelect ? deptSelect.getAttribute('data-old-dept') : null;
    const oldCourseId = deptSelect ? deptSelect.getAttribute('data-old-course') : null;
    const oldMajorId = courseSelect ? courseSelect.getAttribute('data-old-major') : null;

    function resetMajorSelector() {
        if (!majorField || !majorSelect) {
            return;
        }

        majorField.hidden = true;
        majorSelect.required = false;
        majorSelect.disabled = true;
        majorSelect.innerHTML = '<option value="">Choose a program first</option>';
        majorSelect.value = '';
        if (majorLoadError) {
            majorLoadError.hidden = true;
            majorLoadError.textContent = '';
        }
    }

    function loadMajors(courseId, selectedMajorId = null) {
        if (!majorField || !majorSelect) {
            return;
        }

        resetMajorSelector();
        if (!courseId) {
            return;
        }

        majorSelect.innerHTML = '<option value="">Loading majors...</option>';
        fetch(`/api/courses/${courseId}/majors`)
            .then(response => {
                if (!response.ok) {
                    throw new Error('The major list could not be loaded.');
                }

                return response.json();
            })
            .then(data => {
                if (courseSelect.value !== String(courseId)) {
                    return;
                }

                if (data.length === 0) {
                    resetMajorSelector();
                    return;
                }

                majorField.hidden = false;
                majorSelect.required = true;
                majorSelect.disabled = false;
                majorSelect.innerHTML = '<option value="">Select major</option>';
                data.forEach(major => {
                    const option = document.createElement('option');
                    option.value = major.id;
                    option.textContent = major.name;
                    if (selectedMajorId && String(major.id) === String(selectedMajorId)) {
                        option.selected = true;
                    }
                    majorSelect.appendChild(option);
                });
            })
            .catch(error => {
                if (courseSelect.value !== String(courseId)) {
                    return;
                }

                majorField.hidden = false;
                majorSelect.disabled = true;
                majorSelect.innerHTML = '<option value="">Unable to load majors</option>';
                if (majorLoadError) {
                    majorLoadError.textContent = error.message;
                    majorLoadError.hidden = false;
                }
            });
    }

    function loadCourses(departmentId, selectedCourseId = null) {
        if (!departmentId) {
            courseSelect.innerHTML = '<option value="">Select Department First</option>';
            courseSelect.disabled = true;
            resetMajorSelector();
            return;
        }

        resetMajorSelector();
        courseSelect.innerHTML = '<option value="">Loading courses...</option>';
        courseSelect.disabled = true;

        fetch(`/api/departments/${departmentId}/courses`)
            .then(res => res.json())
            .then(data => {
                courseSelect.innerHTML = data.length > 0
                    ? '<option value="">Select program</option>'
                    : '<option value="">No programs offered for the active term</option>';
                data.forEach(course => {
                    let option = document.createElement('option');
                    option.value = course.id;
                    option.textContent = course.name;
                    if (selectedCourseId && String(course.id) === String(selectedCourseId)) {
                        option.selected = true;
                    }
                    courseSelect.appendChild(option);
                });
                courseSelect.disabled = data.length === 0;
                if (courseSelect.value) {
                    loadMajors(courseSelect.value, oldMajorId);
                }
            })
            .catch(err => {
                console.error('Course load error:', err);
                courseSelect.innerHTML = '<option value="">Error loading courses</option>';
            });
    }

    if (deptSelect) {
        deptSelect.addEventListener('change', function() {
            loadCourses(this.value);
        });

        if (courseSelect) {
            courseSelect.addEventListener('change', function() {
                loadMajors(this.value);
            });
        }

        if (deptSelect.value) {
            loadCourses(deptSelect.value, oldCourseId);
        }
    }
});