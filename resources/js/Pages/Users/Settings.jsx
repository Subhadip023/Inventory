import React, { useEffect } from 'react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import FormSelect from '@/Components/Form/FormSelect';
import { Link, useForm, usePage } from '@inertiajs/react';
import { applyTheme } from '@/utils/theme';
import SaveButton from '@/Components/Buttons/SaveButton';
import {MdArrowBack} from 'react-icons/md'
const Store = () => {
    const { theme_mode } = usePage().props;
    const settingsForm = useForm({ theme: theme_mode });

    // Shown at once; goes back to the saved theme if the page is left without saving.
    const changeTheme = (e) => {
        applyTheme(e.target.value);
        settingsForm.setData('theme', e.target.value);
    };
    useEffect(() => () => applyTheme(theme_mode), [theme_mode]);

   const saveSetting = (e) => {
    e.preventDefault();
    settingsForm.post(route('settings.store'));
   }

    const themes=[
        {id:'light',name:'Light'},
        {id:'dark',name:'Dark'},
        {id:'system',name:'System'},
        ]
    return (
       <DashboardLayout head={'Settings'}>

        <CardContainer >
            <div  className='flex items-center justify-start gap-x-2'>
              
                                 <Link href={route('dashboard')} className=""><MdArrowBack className='text-4xl hover:scale-105 text-mainColor' /></Link>

                <h1 className="text-2xl sm:text-3xl font-bold text-mainColor mt-2 mb-4">
                
                Settings
                </h1>
            </div>
           
       
            <section  >
              <div>
                <FormSelect id={'theme'} label={'Theme'} options={themes} width='w-full sm:w-64' value={settingsForm.data.theme} onChange={changeTheme}/>
              </div>
              <div className='flex justify-end mt-5'>
                <SaveButton onClick={saveSetting}>Save</SaveButton>
              </div>
            </section>
        </CardContainer>

       </DashboardLayout>

    );
}

export default Store;
