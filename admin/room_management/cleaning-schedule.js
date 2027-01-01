(() => {
  const box = document.getElementById('scheduleForm');
  const form = document.getElementById('scheduleFormSubmit');
  const msg = document.getElementById('scheduleMsg');

  document.getElementById('addScheduleBtn').addEventListener('click', () => {
    box.hidden = false;
    box.style.display = 'block'; // overrides CSS that hides .add-form
    box.scrollIntoView({ block: 'nearest' });
    msg.textContent = '';
  });

  document.getElementById('cancelSchedule').addEventListener('click', () => {
    form.reset();
    box.hidden = true;
    box.style.display = 'none';
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const save = form.querySelector('[type="submit"]');
    save.disabled = true;
    msg.textContent = 'Saving...';

    try {
      const res = await fetch('add_cleaning_schedule.php', {
        method: 'POST',
        body: new FormData(form)
      });
      const data = await res.json();
      msg.textContent = data.message;
      if (data.success) form.reset();
    } catch {
      msg.textContent = 'Could not reach the server. Make sure Apache is running.';
    } finally {
      save.disabled = false;
    }
  });
})();